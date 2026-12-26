<?php

namespace App\Http\Controllers;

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
            'compared' => $this->comparedWithType($rooms),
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
     * What each room is missing, or has more of, than its room type holds, counted by asset type. Retired assets do not
     * count. Rooms that match, and rooms of a type that holds nothing yet, are left out.
     *
     * @return array<int, array{missing: array<string, int>, extra: array<string, int>}> by room id
     */
    private function comparedWithType(Collection $rooms): array
    {
        $rooms = $rooms->whereNotNull('hams_room_class_id');
        $holds = HamsRoomClassController::items($rooms->pluck('hams_room_class_id')->unique()->values()->all())->groupBy('room_class_id')
            ->map(fn (Collection $items) => $items->groupBy('type')->map(fn (Collection $rows) => (int) $rows->sum('quantity')));
        $present = DB::table('assets')->join('models', 'models.id', '=', 'assets.model_id')->join('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->whereIn('assets.location_id', $rooms->pluck('id'))->whereNull('assets.deleted_at')
            ->where(fn ($query) => $query->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0))
            ->groupBy('assets.location_id', 'categories.name')
            ->get(['assets.location_id', 'categories.name as type', DB::raw('count(*) as total')])->groupBy('location_id')
            ->map(fn (Collection $rows) => $rows->pluck('total', 'type')->map(fn ($total) => (int) $total));

        $compared = [];
        foreach ($rooms as $room) {
            if (! $wanted = $holds->get($room->hams_room_class_id)) {
                continue;
            }
            $has = $present->get($room->id, collect());
            $more = fn (Collection $these, Collection $those) => $these->map(fn (int $count, string $type) => $count - $those->get($type, 0))
                ->filter(fn (int $count) => $count > 0)->sortKeys()->all();
            $difference = ['missing' => $more($wanted, $has), 'extra' => $more($has, $wanted)];
            if (array_filter($difference)) {
                $compared[$room->id] = $difference;
            }
        }

        return $compared;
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
        $data = $this->floorFields($request, $property);
        $floor = DB::transaction(function () use ($property, $data): int {
            $id = DB::table('locations')->insertGetId([
                'name' => $data['name'], 'hams_type' => 'floor', 'hams_sort_order' => $data['sort_order'],
                'company_id' => $property, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->record($property, $id, 'Floor created', null, $data);

            return $id;
        });

        return $this->toFloor($floor)->with('success', trans('hams/locations.floor_created', ['name' => $data['name']]));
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
        $floor = DB::transaction(function () use ($property, $room, $data): int {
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
            $before = ['name' => $old->name, 'out_of_service' => (bool) $old->hams_out_of_service, 'type' => $old->hams_room_type, 'class' => self::className($old->hams_room_class_id)];
            $after = ['name' => $name, 'out_of_service' => $outOfService, 'type' => $kind, 'class' => self::className($class)];
            if ($before === $after) {
                return $old->parent_id;
            }
            DB::table('locations')->where('id', $room)
                ->update(['name' => $name, 'hams_out_of_service' => $outOfService, 'hams_room_type' => $kind, 'hams_room_class_id' => $class, 'updated_at' => now()]);
            $action = $before['out_of_service'] !== $outOfService ? ($outOfService ? 'Room set out of service' : 'Room returned to service')
                : ($before['name'] !== $name ? 'Room renamed' : ($before['type'] !== $kind ? 'Kind of space changed' : 'Room class changed'));
            $this->record($property, $room, $action, $before, $after);

            return $old->parent_id;
        });

        return $this->toFloor($floor, $room)->with('success', trans('hams/locations.room_saved'));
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
        $ids = collect($data['rooms'])->map(fn ($id) => is_numeric($id) ? (int) $id : 0)->unique();
        $class = (int) $data['bulk_type'];
        $name = self::className($class);

        $changed = DB::transaction(function () use ($property, $ids, $class, $name): int {
            $rooms = $this->locations($property)->where('hams_type', 'room')->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            foreach ($ids->diff($rooms->keys()) as $unknown) {
                $this->room($property, $unknown);
            }
            if ($rooms->contains(fn ($room) => $room->hams_room_type !== 'guest_room')) {
                throw ValidationException::withMessages(['rooms' => trans('hams/locations.bulk_guest_only')]);
            }
            $rooms = $rooms->filter(fn ($room) => (int) $room->hams_room_class_id !== $class);
            DB::table('locations')->whereIn('id', $rooms->keys())->update(['hams_room_class_id' => $class, 'updated_at' => now()]);
            $names = HamsRoomClassController::classes($property)->pluck('name', 'id');
            foreach ($rooms as $room) {
                $this->record($property, $room->id, 'Room class changed', ['class' => $names[$room->hams_room_class_id] ?? null], ['class' => $name]);
            }

            return $rooms->count();
        });

        return back()->with('success', trans_choice('hams/locations.bulk_saved', $changed, ['count' => $changed, 'type' => $name]));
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
