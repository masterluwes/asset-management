<?php

namespace App\Http\Controllers;

use App\Helpers\HamsCatalog;
use App\Helpers\HamsRoomContents;
use App\Helpers\HamsRoomTypes;
use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Floors and rooms of the signed-in user's property, stored as Snipe-IT locations.
 * Property Admins manage them; Staff and Maintenance Personnel can only view them.
 */
class HamsLocationController extends Controller
{
    use ResolvesHamsProperty;

    /** Kinds of space, kept in hams_room_type; "room type" on the screens is the room class (TI2-183). */
    public const ROOM_TYPES = ['guest_room', 'public_area', 'back_of_house'];

    private const RANGE_LIMIT = 200;

    /** Most rooms one "Set room type" may change; more than any floor has. */
    private const BULK_LIMIT = 500;

    private function locations(int $property)
    {
        return DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')->whereNull('deleted_at');
    }

    private function floor(int $property, int $id, bool $lock = false): object
    {
        $query = $this->locations($property)->where('hams_type', 'floor')->where('id', $id);
        $floor = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $floor) {
            $this->logOtherPropertyLocation($property, $id);
            abort(404);
        }

        return $floor;
    }

    private function room(int $property, int $id, bool $lock = false): object
    {
        $query = $this->locations($property)->where('hams_type', 'room')->where('id', $id);
        $room = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $room) {
            $this->logOtherPropertyLocation($property, $id);
            abort(404);
        }

        return $room;
    }

    /**
     * Whether a floor or room has ever held an asset, deleted assets included.
     * The hams_used flag is set by MySQL triggers; other drivers rely on the asset check.
     */
    private function hasBeenUsed(object $location): bool
    {
        return (bool) $location->hams_used || DB::table('assets')
            ->where(fn ($query) => $query->where('location_id', $location->id)->orWhere('rtd_location_id', $location->id))
            ->exists()
            // An inspected room stays, even after its assets moved out (TI2-151).
            || DB::table('hams_inspections')->where('room_id', $location->id)->exists();
    }

    public static function roomKey(string $number): string
    {
        return strtoupper(preg_replace('/\s+/', '', $number));
    }

    /**
     * The floors, with the rooms of one of them only (TI2-191): a big hotel has hundreds.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $property = $this->propertyId();
        $goTo = is_string($request->query('go')) ? mb_substr(trim($request->query('go')), 0, 20) : '';
        if ($goTo !== '' && $found = $this->locations($property)->where('hams_type', 'room')->where('hams_room_key', self::roomKey($goTo))->first(['id', 'parent_id'])) {
            return $this->toFloor($found->parent_id, $found->id);
        }

        $floors = $this->locations($property)->where('hams_type', 'floor')
            ->orderBy('hams_sort_order')->orderBy('name')->orderBy('id')->get();
        $asked = $request->query('floor') ?? $request->old('floor_id');
        $asked = is_numeric($asked) ? (int) $asked : null;
        $this->logOtherPropertyLocation($property, $asked);
        $floor = $floors->firstWhere('id', $asked) ?? $floors->first();
        $rooms = $floor ? $this->locations($property)->where('hams_type', 'room')->where('parent_id', $floor->id)->get()
            ->sortBy('hams_room_number', SORT_NATURAL | SORT_FLAG_CASE) : collect();
        $classes = HamsRoomClassController::choices($property);
        // ?type= shows only the rooms of one room type, or the guest rooms with "none" yet; anything else shows them all.
        $type = $request->query('type');
        $type = is_string($type) && ($type === 'none' || (ctype_digit($type) && $classes->has((int) $type))) ? $type : null;
        $ofType = fn ($query) => $type === 'none' ? $query->where('hams_room_type', 'guest_room')->whereNull('hams_room_class_id')
            : $query->when($type, fn ($query) => $query->where('hams_room_class_id', (int) $type));
        $floorIsEmpty = $rooms->isEmpty();
        $rooms = $rooms->whereIn('id', $type === null ? $rooms->pluck('id') : $ofType($this->locations($property)->where('hams_type', 'room'))->pluck('id'));
        $assetCounts = DB::table('assets')->whereNull('deleted_at')
            ->whereIn('location_id', $rooms->pluck('id'))
            ->groupBy('location_id')->pluck(DB::raw('count(*)'), 'location_id');

        return view('hams.locations.index', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'floors' => $floors,
            'floor' => $floor,
            'rooms' => $rooms,
            'floorIsEmpty' => $floorIsEmpty,
            'type' => $type,
            'compared' => $this->comparedWithType($property, $rooms),
            'roomCounts' => $ofType($this->locations($property)->where('hams_type', 'room'))->groupBy('parent_id')->pluck(DB::raw('count(*)'), 'parent_id'),
            // Property Admins open the registry; the other roles their "Room assets" list.
            'assetsRoute' => auth()->user()->hamsRole() === 'property' ? 'hams.assets.index' : 'hams.assets.rooms',
            'goTo' => $goTo,
            'assetCounts' => $assetCounts,
            'canManage' => auth()->user()->hamsCan('manage_rooms'),
            'roomClasses' => $classes,
        ]);
    }

    /**
     * How many usual assets each room can still get, and how many extra ones it has, next to its room type. Rooms that
     * match, and rooms of a type that holds nothing yet, are left out.
     *
     * @return array<int, array{to_add: int, extra: int}> by room id
     */
    private function comparedWithType(int $property, Collection $rooms): array
    {
        $rooms = $rooms->whereNotNull('hams_room_class_id');
        $listed = DB::table('hams_room_class_items')->whereIn('room_class_id', $rooms->pluck('hams_room_class_id')->unique())->distinct()->pluck('room_class_id');

        return HamsRoomContents::of($property, $rooms->whereIn('hams_room_class_id', $listed))
            ->map(fn (Collection $rows) => ['to_add' => (int) $rows->sum('to_add'), 'extra' => (int) $rows->sum('extra')])
            ->filter(fn (array $counts) => array_filter($counts) !== [])->all();
    }

    /** One room: what is wrong in it, what it holds and what its room type usually has. Every role of the property can open it. */
    public function showRoom(int $room): View
    {
        $property = $this->propertyId();
        $room = $this->room($property, $room);
        $company = DB::table('companies')->where('id', $property)->first(['name', 'property_code', 'hams_inspection_interval_days']);
        $rows = HamsRoomContents::of($property, collect([$room]))[$room->id];
        $assets = $rows->pluck('assets')->collapse();

        return view('hams.locations.room', [
            'property' => $company,
            'room' => $room,
            'floor' => DB::table('locations')->where('id', $room->parent_id)->first(['id', 'name']),
            'type' => self::className($room->hams_room_class_id),
            'areas' => $rows->groupBy(fn (object $row) => (string) $row->area),
            'counts' => ['added' => $assets->count() - (int) $rows->sum('extra'), 'extra' => (int) $rows->sum('extra'), 'to_add' => (int) $rows->sum('to_add')],
            'problems' => $assets->whereIn('state', ['send', 'repair', 'missing'])->sortBy('since')->values(),
            'inspected' => HamsInspectionController::rooms($property, $room->parent_id, $company->hams_inspection_interval_days, true)->firstWhere('id', $room->id),
            'canManage' => auth()->user()->hamsCan('manage_rooms'),
            'canRegister' => $this->canManageAssets(),
            'canInspect' => auth()->user()->hamsCan('inspect_rooms'),
            'roomClasses' => HamsRoomClassController::choices($property),
        ]);
    }

    /** "This room has none": the app stops offering a usual asset for this room, until it is undone. */
    public function markNone(Request $request, int $room): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $data = $request->validate([
            'type' => ['required', 'integer', Rule::in(HamsCatalog::types($property)->pluck('categories.id'))],
            'area' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
        ]);
        $name = DB::transaction(function () use ($property, $room, $data): string {
            $found = $this->room($property, $room, true);
            $row = HamsRoomContents::of($property, collect([$found]))[$room]
                ->first(fn (object $row) => $row->type_id === (int) $data['type'] && $row->area === (($data['area'] ?? null) ?: null));
            if (! $row || $row->to_add === 0) {
                throw ValidationException::withMessages(['type' => trans('hams/rooms.none_nothing')]);
            }
            DB::table('hams_room_none')->updateOrInsert(['room_id' => $room, 'category_id' => $row->type_id, 'area' => (string) $row->area], [
                'company_id' => $property, 'quantity' => ($row->none->quantity ?? 0) + $row->to_add, 'marked_by' => auth()->id(),
                'marked_by_name' => auth()->user()->display_name ?: auth()->user()->getFullNameAttribute(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->record($property, $room, 'Marked as not in this room', null, ['asset_type' => $row->type]);

            return $row->type;
        });

        return to_route('hams.locations.rooms.show', $room)->with('success', trans('hams/rooms.none_saved', ['type' => $name]));
    }

    public function undoNone(int $room, int $mark): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $this->room($property, $room);
        $found = DB::table('hams_room_none')->where('id', $mark)->where('room_id', $room)->where('company_id', $property)->first() ?? abort(404);
        $type = DB::table('categories')->where('id', $found->category_id)->value('name');
        DB::transaction(function () use ($property, $room, $mark, $type) {
            DB::table('hams_room_none')->where('id', $mark)->delete();
            $this->record($property, $room, 'Mark removed', ['asset_type' => $type], null);
        });

        return to_route('hams.locations.rooms.show', $room)->with('success', trans('hams/rooms.none_undone', ['type' => $type]));
    }

    /**
     * Back to one floor and, after a change to a room, to that room instead of the top of the page.
     */
    private function toFloor(int $floor, ?int $room = null): RedirectResponse
    {
        $page = to_route('hams.locations.index', ['floor' => $floor]);

        return $room ? $page->withFragment('room-'.$room)->with('changed_room', $room) : $page;
    }

    public function storeFloor(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        [$floor, $name] = DB::transaction(function () use ($request, $property): array {
            // Checked while the property is locked, so two presses at once never make the same floor twice.
            DB::table('companies')->where('id', $property)->lockForUpdate()->value('id');
            $data = $this->floorFields($request, $property);
            $id = DB::table('locations')->insertGetId([
                'name' => $data['name'], 'hams_type' => 'floor', 'hams_sort_order' => $data['sort_order'],
                'company_id' => $property, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->record($property, $id, 'Floor created', null, $data);

            return [$id, $data['name']];
        });

        return $this->toFloor($floor)->with('success', trans('hams/locations.floor_created', ['name' => $name]));
    }

    /** Most floors added at once; taller than any building. */
    private const FLOOR_LIMIT = 100;

    /** Adds "Floor 2" to "Floor 12" in one go, after the floors that are there. Names already used are skipped. */
    public function storeFloors(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $data = $request->validate([
            'first' => ['required', 'integer', 'min:1', 'max:999'],
            'last' => ['required', 'integer', 'gte:first', 'max:999', 'lte:'.((int) $request->input('first') + self::FLOOR_LIMIT - 1)],
        ], ['last.gte' => trans('hams/rooms.floors_order'), 'last.lte' => trans('hams/rooms.floors_limit', ['count' => self::FLOOR_LIMIT])]);
        $added = DB::transaction(function () use ($property, $data): int {
            DB::table('companies')->where('id', $property)->lockForUpdate()->value('id');
            $floors = $this->locations($property)->where('hams_type', 'floor')->get(['name', 'hams_sort_order']);
            $taken = $floors->map(fn (object $floor) => mb_strtolower($floor->name))->flip();
            $order = (int) ($floors->max('hams_sort_order') ?? -1);
            $added = 0;
            foreach (range((int) $data['first'], (int) $data['last']) as $number) {
                $name = trans('hams/assets.floor_label', ['floor' => $number]);
                // "2" and "Floor 2" are the same floor to people.
                if (isset($taken[(string) $number]) || isset($taken[mb_strtolower($name)])) {
                    continue;
                }
                $order = min(999, $order + 1);
                $id = DB::table('locations')->insertGetId(['name' => $name, 'hams_type' => 'floor', 'hams_sort_order' => $order, 'company_id' => $property,
                    'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                $this->record($property, $id, 'Floor created', null, ['name' => $name, 'sort_order' => $order]);
                $added++;
            }

            return $added;
        });
        $skipped = (int) $data['last'] - (int) $data['first'] + 1 - $added;

        return to_route('hams.locations.index')->with('success', trim(trans_choice('hams/rooms.floors_added', $added, ['count' => $added]).' '
            .($skipped ? trans_choice('hams/rooms.floors_skipped', $skipped, ['count' => $skipped]) : '')));
    }

    public function updateFloor(Request $request, int $floor): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $data = $this->floorFields($request, $property, $floor);
        DB::transaction(function () use ($property, $floor, $data) {
            $old = $this->floor($property, $floor, true);
            $before = ['name' => $old->name, 'sort_order' => (int) $old->hams_sort_order];
            if ($before === $data) {
                return;
            }
            DB::table('locations')->where('id', $floor)
                ->update(['name' => $data['name'], 'hams_sort_order' => $data['sort_order'], 'updated_at' => now()]);
            $this->record($property, $floor, 'Floor updated', $before, $data);
        });

        return $this->toFloor($floor)->with('success', trans('hams/locations.floor_saved'));
    }

    public function destroyFloor(int $floor): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        DB::transaction(function () use ($property, $floor) {
            $old = $this->floor($property, $floor, true);
            if ($this->hasBeenUsed($old) || DB::table('locations')->where('parent_id', $floor)->whereNull('deleted_at')->exists()) {
                throw ValidationException::withMessages(['floor' => trans('hams/locations.floor_not_removable')]);
            }
            DB::table('locations')->where('id', $floor)->update(['deleted_at' => now(), 'updated_at' => now()]);
            $this->record($property, $floor, 'Floor removed', ['name' => $old->name], null);
        });

        return to_route('hams.locations.index')->with('success', trans('hams/locations.floor_removed'));
    }

    /**
     * @return array{name: string, sort_order: int}
     */
    private function floorFields(Request $request, int $property, ?int $ignore = null): array
    {
        $request->merge(['name' => is_string($request->name) ? trim($request->name) : $request->name]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ]);
        // Two floors with one name would make every room and asset list ambiguous.
        $taken = DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->whereNull('deleted_at')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->when($ignore, fn ($query) => $query->where('id', '!=', $ignore))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => trans('hams/locations.floor_exists', ['name' => $data['name']])]);
        }

        return ['name' => $data['name'], 'sort_order' => (int) $data['sort_order']];
    }

    /** The Add room page. */
    public function createRoom(Request $request): View|RedirectResponse
    {
        return $this->addPage($request, false);
    }

    /** The Add several rooms page. */
    public function createRange(Request $request): View|RedirectResponse
    {
        return $this->addPage($request, true);
    }

    /**
     * The page that adds one room or several, with what each room type holds beside the form (TI2-183).
     *
     * @param  array<string, mixed>|null  $preview  the numbers to confirm, from storeRange()
     */
    private function addPage(Request $request, bool $several, ?array $preview = null): View|RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $floors = $this->locations($property)->where('hams_type', 'floor')
            ->orderBy('hams_sort_order')->orderBy('name')->orderBy('id')->get();
        if ($floors->isEmpty()) {
            return to_route('hams.locations.index');
        }
        $asked = $preview['floor']->id ?? $request->query('floor') ?? $request->old('floor_id');
        $asked = is_numeric($asked) ? (int) $asked : null;
        $this->logOtherPropertyLocation($property, $asked);

        return view('hams.locations.add', [
            'floors' => $floors,
            'floor' => $floors->firstWhere('id', $asked) ?? $floors->first(),
            'several' => $several,
            'preview' => $preview,
            'roomClasses' => HamsRoomClassController::choices($property),
            'usualClasses' => HamsRoomClassController::usualChoices(),
            'kitchen' => HamsRoomClassController::byArea(HamsRoomTypes::kitchen()),
        ]);
    }

    public function storeRoom(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $request->merge([
            'number' => is_string($request->number) ? preg_replace('/\s+/', ' ', trim($request->number)) : $request->number,
            'name' => is_string($request->name) ? trim($request->name) : $request->name,
        ]);
        $data = $request->validate([
            'floor_id' => ['required', 'integer'],
            'number' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9 -]+$/D', 'not_regex:/^[0 -]+$/D'],
            'name' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(self::ROOM_TYPES)],
            ...HamsRoomClassController::choiceRules($request, $property),
        ], ['number.regex' => trans('hams/locations.number_format'), 'number.not_regex' => trans('hams/locations.room_zero')] + HamsRoomClassController::messages());

        $room = DB::transaction(function () use ($property, $data): int {
            $floor = $this->floor($property, (int) $data['floor_id'], true);
            if ($this->existingKeys($property, [$data['number']])->isNotEmpty()) {
                throw ValidationException::withMessages(['number' => trans('hams/locations.room_exists', ['number' => $data['number']])]);
            }

            return $this->insertRoom($property, $floor, $data['number'], $data['name'] ?: null, $data['type'], HamsRoomClassController::chosen($property, $data));
        });

        return $this->toFloor((int) $data['floor_id'], $room)->with('success', trans('hams/locations.room_created', ['number' => $data['number']]));
    }

    /**
     * Shows a preview of a numeric range first; saves it only when the preview is confirmed.
     */
    public function storeRange(Request $request): View|RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $data = $request->validate([
            'floor_id' => ['required', 'integer'],
            'from' => ['required', 'integer', 'min:1', 'max:99999'],
            'to' => ['required', 'integer', 'min:1', 'max:99999', 'gte:from', 'lte:'.((int) $request->from + self::RANGE_LIMIT - 1)],
            'type' => ['required', Rule::in(self::ROOM_TYPES)],
            ...HamsRoomClassController::choiceRules($request, $property),
            'confirm' => ['sometimes', 'boolean'],
        ], ['to.lte' => trans('hams/locations.range_limit', ['count' => self::RANGE_LIMIT]), 'from.min' => trans('hams/locations.room_zero'), 'to.min' => trans('hams/locations.room_zero')] + HamsRoomClassController::messages());
        $floor = $this->floor($property, (int) $data['floor_id']);
        $numbers = array_map('strval', range((int) $data['from'], (int) $data['to']));

        if (! $request->boolean('confirm')) {
            $existing = $this->existingKeys($property, $numbers);

            return $this->addPage($request, true, [
                'floor' => $floor, 'type' => $data['type'], 'from' => $data['from'], 'to' => $data['to'],
                // The chosen room type goes on to the confirmation; a new one is only made there.
                'choice' => array_filter(array_intersect_key($data, array_flip(['room_class_id', 'new_type_name', 'new_type_copy', 'new_type_kitchen']))),
                'class_name' => HamsRoomClassController::chosenName($property, $data),
                'new' => array_values(array_filter($numbers, fn ($number) => ! $existing->contains($number))),
                'skipped' => $existing->all(),
            ]);
        }

        $skipped = DB::transaction(function () use ($property, $data, $numbers) {
            $floor = $this->floor($property, (int) $data['floor_id'], true);
            $existing = $this->existingKeys($property, $numbers);
            $new = array_filter($numbers, fn ($number) => ! $existing->contains($number));
            $class = $new ? HamsRoomClassController::chosen($property, $data) : null;
            foreach ($new as $number) {
                $this->insertRoom($property, $floor, $number, null, $data['type'], $class);
            }

            return $existing;
        });

        $created = count($numbers) - $skipped->count();

        return $this->toFloor((int) $data['floor_id'])->with('success', trans_choice('hams/locations.range_created', $created, [
            'count' => $created,
            'skipped' => $skipped->isEmpty() ? trans('hams/locations.none') : $skipped->implode(', '),
        ]));
    }

    /**
     * Room keys from $numbers that are already used in the property.
     */
    private function existingKeys(int $property, array $numbers): Collection
    {
        return $this->locations($property)->where('hams_type', 'room')
            ->whereIn('hams_room_key', array_map([self::class, 'roomKey'], $numbers))
            ->pluck('hams_room_key')->sort(SORT_NATURAL)->values();
    }

    private function insertRoom(int $property, object $floor, string $number, ?string $name, string $type, ?int $class): int
    {
        try {
            $id = DB::table('locations')->insertGetId([
                'name' => $name ?? $number, 'hams_type' => 'room', 'parent_id' => $floor->id, 'company_id' => $property,
                'hams_room_number' => $number, 'hams_room_key' => self::roomKey($number), 'hams_room_type' => $type,
                'hams_room_class_id' => $class,
                'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['number' => trans('hams/locations.room_exists', ['number' => $number])]);
        }
        $this->record($property, $id, 'Room created', null,
            ['floor' => $floor->name, 'number' => $number, 'name' => $name, 'type' => $type]
            + ($class ? ['class' => self::className($class)] : []));

        return $id;
    }

    public function updateRoom(Request $request, int $room): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $request->merge(['name' => is_string($request->name) ? trim($request->name) : $request->name]);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(['in_service', 'out_of_service'])],
            'type' => ['sometimes', 'required', Rule::in(self::ROOM_TYPES)],
            // Only guest rooms have a room type; for other spaces what was sent is ignored.
            'room_class_id' => $request->input('type', 'guest_room') === 'guest_room' ? HamsRoomClassController::rule($property) : ['exclude'],
        ], ['room_class_id.*' => trans('hams/room-classes.class_invalid')]);
        $newType = null;
        $floor = DB::transaction(function () use ($property, $room, $data, &$newType): int {
            $old = $this->room($property, $room, true);
            $name = $data['name'] ?: $old->hams_room_number;
            $outOfService = $data['status'] === 'out_of_service';
            // A form without these fields (such as a quick status change) keeps the room's kind of space and type.
            $kind = $data['type'] ?? $old->hams_room_type;
            $class = $kind !== 'guest_room' ? null : (array_key_exists('room_class_id', $data) ? ((int) $data['room_class_id'] ?: null) : $old->hams_room_class_id);
            // A guest room from before room types may stay without one, but a type is never taken off again.
            if ($kind === 'guest_room' && ! $class && ($old->hams_room_class_id || $old->hams_room_type !== 'guest_room')) {
                throw ValidationException::withMessages(['room_class_id' => trans('hams/room-classes.class_required')]);
            }
            // Another room type is saved from its own preview; what else changed is saved now.
            if ($class && $old->hams_room_class_id && $class !== (int) $old->hams_room_class_id) {
                [$newType, $class] = [$class, (int) $old->hams_room_class_id];
            }
            $before = ['name' => $old->name, 'out_of_service' => (bool) $old->hams_out_of_service, 'type' => $old->hams_room_type, 'class' => self::className($old->hams_room_class_id)];
            $after = ['name' => $name, 'out_of_service' => $outOfService, 'type' => $kind, 'class' => self::className($class)];
            if ($before === $after) {
                return $old->parent_id;
            }
            if ($kind !== 'guest_room') {
                DB::table('hams_room_none')->where('room_id', $room)->delete();
            }
            DB::table('locations')->where('id', $room)
                ->update(['name' => $name, 'hams_out_of_service' => $outOfService, 'hams_room_type' => $kind, 'hams_room_class_id' => $class, 'updated_at' => now()]);
            $action = $before['out_of_service'] !== $outOfService ? ($outOfService ? 'Room set out of service' : 'Room returned to service')
                : ($before['name'] !== $name ? 'Room renamed' : ($before['type'] !== $kind ? 'Kind of space changed' : 'Room class changed'));
            $this->record($property, $room, $action, $before, $after);

            return $old->parent_id;
        });

        if ($newType) {
            return to_route('hams.locations.rooms.change-type', ['rooms' => [$room], 'type' => $newType]);
        }
        $page = $request->input('from') === 'room' ? to_route('hams.locations.rooms.show', $room) : $this->toFloor($floor, $room);

        return $page->with('success', trans('hams/locations.room_saved'));
    }

    /**
     * What a new room type means for rooms that already have one: what can be added, what is not usual in the new type, and
     * the "This room has none" marks. Nothing is added, moved or retired by it.
     */
    public function changeType(Request $request): View|RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $type = $request->integer('type');
        $name = HamsRoomClassController::classes($property)->where('id', $type)->value('name') ?? abort(404);
        $rooms = $this->chosenGuestRooms($property, $request->input('rooms'))->where('hams_room_class_id', '!=', $type);
        if ($rooms->isEmpty()) {
            return to_route('hams.locations.index');
        }
        $after = HamsRoomContents::of($property, $rooms->map(fn (object $room) => (object) ['id' => $room->id, 'hams_room_class_id' => $type]));
        $rows = $after->collapse();
        $count = fn (string $what) => $rows->where($what, '>', 0)->groupBy('type')->map(fn (Collection $same) => (int) $same->sum($what))->sortKeys();

        return view('hams.locations.change-type', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'rooms' => $rooms,
            'type' => $type,
            'name' => $name,
            'oldName' => $rooms->pluck('hams_room_class_id')->unique()->count() === 1 ? self::className($rooms->first()->hams_room_class_id) : null,
            'toAdd' => $count('to_add'),
            'extra' => $count('extra'),
            'assets' => $rows->sum(fn (object $row) => $row->assets->count()),
            // A mark only matters for something the new type has.
            'marks' => $after->flatMap(fn (Collection $rows, int $room) => $rows->filter(fn (object $row) => $row->none && $row->wanted > 0)
                ->map(fn (object $row) => (object) ['id' => $row->none->id, 'type' => $row->type, 'date' => $row->none->created_at, 'room' => $rooms->firstWhere('id', $room)->hams_room_number])),
        ]);
    }

    /** @return Collection<int, object> the chosen rooms, all guest rooms of the property */
    private function chosenGuestRooms(int $property, mixed $ids, bool $lock = false): Collection
    {
        $ids = collect(is_array($ids) ? $ids : [])->map(fn ($id) => is_numeric($id) ? (int) $id : 0)->unique()->take(self::BULK_LIMIT);
        $query = $this->locations($property)->where('hams_type', 'room')->whereIn('id', $ids)->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key');
        $rooms = ($lock ? $query->lockForUpdate() : $query)->get();
        foreach ($ids->diff($rooms->pluck('id')) as $unknown) {
            $this->room($property, $unknown);
        }
        if ($rooms->contains(fn ($room) => $room->hams_room_type !== 'guest_room')) {
            throw ValidationException::withMessages(['rooms' => trans('hams/locations.bulk_guest_only')]);
        }

        return $rooms;
    }

    /** Gives many rooms the same room type at once. Their assets stay as they are. */
    public function setRoomTypes(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $data = $request->validate([
            'rooms' => ['required', 'array', 'max:'.self::BULK_LIMIT],
            'bulk_type' => ['required', ...array_slice(HamsRoomClassController::rule($property), 1)],
        ], ['rooms.max' => trans('hams/locations.bulk_limit', ['count' => self::BULK_LIMIT]), 'rooms.*' => trans('hams/locations.bulk_none'),
            'bulk_type.required' => trans('hams/room-classes.class_required'), 'bulk_type.*' => trans('hams/room-classes.class_invalid')]);
        $class = (int) $data['bulk_type'];
        $name = self::className($class);
        // Rooms that already have another type show the preview first.
        if (! $request->boolean('confirmed') && $this->chosenGuestRooms($property, $data['rooms'])
            ->contains(fn ($room) => $room->hams_room_class_id && (int) $room->hams_room_class_id !== $class)) {
            return to_route('hams.locations.rooms.change-type', ['rooms' => array_values($data['rooms']), 'type' => $class]);
        }
        $keep = array_filter((array) $request->input('keep', []), 'is_numeric');

        $changed = DB::transaction(function () use ($property, $data, $class, $name, $keep): int {
            $rooms = $this->chosenGuestRooms($property, $data['rooms'], true)->keyBy('id')->filter(fn ($room) => (int) $room->hams_room_class_id !== $class);
            DB::table('hams_room_none')->whereIn('room_id', $rooms->keys())->whereNotIn('id', $keep)->delete();
            DB::table('locations')->whereIn('id', $rooms->keys())->update(['hams_room_class_id' => $class, 'updated_at' => now()]);
            $names = HamsRoomClassController::classes($property)->pluck('name', 'id');
            foreach ($rooms as $room) {
                $this->record($property, $room->id, 'Room class changed', ['class' => $names[$room->hams_room_class_id] ?? null], ['class' => $name]);
            }

            return $rooms->count();
        });

        $page = ! $request->boolean('confirmed') ? back() : (count($data['rooms']) === 1 ? to_route('hams.locations.rooms.show', (int) head($data['rooms']))
            : to_route('hams.locations.index', ['floor' => DB::table('locations')->where('id', (int) head($data['rooms']))->value('parent_id')]));

        return $page->with('success', trans_choice('hams/locations.bulk_saved', $changed, ['count' => $changed, 'type' => $name]));
    }

    public function destroyRoom(int $room): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $floor = DB::transaction(function () use ($property, $room): int {
            $old = $this->room($property, $room, true);
            if ($this->hasBeenUsed($old)) {
                throw ValidationException::withMessages(['room' => trans('hams/locations.room_not_removable')]);
            }
            DB::table('locations')->where('id', $room)
                ->update(['deleted_at' => now(), 'hams_room_key' => null, 'updated_at' => now()]);
            $this->record($property, $room, 'Room removed', ['number' => $old->hams_room_number, 'name' => $old->name], null);

            return $old->parent_id;
        });

        return $this->toFloor($floor)->with('success', trans('hams/locations.room_removed'));
    }

    /** A room class's name for the history, or null for no class. */
    private static function className(mixed $class): ?string
    {
        return $class ? DB::table('hams_room_classes')->where('id', $class)->value('name') : null;
    }

    private function record(int $property, int $location, string $action, ?array $before, ?array $after): void
    {
        DB::table('hams_location_history')->insert([
            'company_id' => $property, 'location_id' => $location,
            'actor_id' => auth()->id(), 'actor_name' => auth()->user()->username,
            'role' => trans('general.hams_roles.'.auth()->user()->hamsRole()), 'action' => $action,
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_value' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
