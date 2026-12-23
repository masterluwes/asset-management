<?php

namespace App\Http\Controllers;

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

    public const ROOM_TYPES = ['guest_room', 'public_area', 'back_of_house'];

    private const RANGE_LIMIT = 200;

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
    public function index(Request $request, ?array $preview = null): View|RedirectResponse
    {
        $property = $this->propertyId();
        $goTo = is_string($request->query('go')) ? mb_substr(trim($request->query('go')), 0, 20) : '';
        if ($goTo !== '' && $found = $this->locations($property)->where('hams_type', 'room')->where('hams_room_key', self::roomKey($goTo))->first(['id', 'parent_id'])) {
            return $this->toFloor($found->parent_id, $found->id);
        }

        $floors = $this->locations($property)->where('hams_type', 'floor')
            ->orderBy('hams_sort_order')->orderBy('name')->orderBy('id')->get();
        // A refused form sent from a range preview comes back without ?floor=, so its own floor is used.
        $asked = $preview['floor']->id ?? $request->query('floor') ?? $request->old('floor_id');
        $asked = is_numeric($asked) ? (int) $asked : null;
        $this->logOtherPropertyLocation($property, $asked);
        $floor = $floors->firstWhere('id', $asked) ?? $floors->first();
        $rooms = $floor ? $this->locations($property)->where('hams_type', 'room')->where('parent_id', $floor->id)->get()
            ->sortBy('hams_room_number', SORT_NATURAL | SORT_FLAG_CASE) : collect();
        $assetCounts = DB::table('assets')->whereNull('deleted_at')
            ->whereIn('location_id', $rooms->pluck('id'))
            ->groupBy('location_id')->pluck(DB::raw('count(*)'), 'location_id');

        return view('hams.locations.index', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'floors' => $floors,
            'floor' => $floor,
            'rooms' => $rooms,
            'roomCounts' => $this->locations($property)->where('hams_type', 'room')->groupBy('parent_id')->pluck(DB::raw('count(*)'), 'parent_id'),
            // Property Admins open the registry; the other roles their "Room assets" list.
            'assetsRoute' => auth()->user()->hamsRole() === 'property' ? 'hams.assets.index' : 'hams.assets.rooms',
            'goTo' => $goTo,
            'assetCounts' => $assetCounts,
            'canManage' => auth()->user()->hamsCan('manage_rooms'),
            'preview' => $preview,
            'roomClasses' => HamsRoomClassController::classes($property)->orderBy('name')->pluck('name', 'id'),
            'history' => DB::table('hams_location_history')->where('company_id', $property)
                ->orderByDesc('id')->limit(15)->get(),
        ]);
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
            'room_class_id' => HamsRoomClassController::rule($property),
        ], ['number.regex' => trans('hams/locations.number_format'), 'number.not_regex' => trans('hams/locations.room_zero'), 'room_class_id.*' => trans('hams/room-classes.class_invalid')]);

        $room = DB::transaction(function () use ($property, $data): int {
            $floor = $this->floor($property, (int) $data['floor_id'], true);
            if ($this->existingKeys($property, [$data['number']])->isNotEmpty()) {
                throw ValidationException::withMessages(['number' => trans('hams/locations.room_exists', ['number' => $data['number']])]);
            }

            return $this->insertRoom($property, $floor, $data['number'], $data['name'] ?: null, $data['type'], $data['room_class_id'] ?? null);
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
            'room_class_id' => HamsRoomClassController::rule($property),
            'confirm' => ['sometimes', 'boolean'],
        ], ['to.lte' => trans('hams/locations.range_limit', ['count' => self::RANGE_LIMIT]), 'from.min' => trans('hams/locations.room_zero'), 'to.min' => trans('hams/locations.room_zero'), 'room_class_id.*' => trans('hams/room-classes.class_invalid')]);
        $floor = $this->floor($property, (int) $data['floor_id']);
        $numbers = array_map('strval', range((int) $data['from'], (int) $data['to']));

        if (! $request->boolean('confirm')) {
            $existing = $this->existingKeys($property, $numbers);

            return $this->index($request, [
                'floor' => $floor, 'type' => $data['type'], 'from' => $data['from'], 'to' => $data['to'], 'room_class_id' => $data['room_class_id'] ?? null,
                'new' => array_values(array_filter($numbers, fn ($number) => ! $existing->contains($number))),
                'skipped' => $existing->all(),
            ]);
        }

        $skipped = DB::transaction(function () use ($property, $data, $numbers) {
            $floor = $this->floor($property, (int) $data['floor_id'], true);
            $existing = $this->existingKeys($property, $numbers);
            foreach ($numbers as $number) {
                if (! $existing->contains($number)) {
                    $this->insertRoom($property, $floor, $number, null, $data['type'], $data['room_class_id'] ?? null);
                }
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

    private function insertRoom(int $property, object $floor, string $number, ?string $name, string $type, mixed $class = null): int
    {
        try {
            $id = DB::table('locations')->insertGetId([
                'name' => $name ?? $number, 'hams_type' => 'room', 'parent_id' => $floor->id, 'company_id' => $property,
                'hams_room_number' => $number, 'hams_room_key' => self::roomKey($number), 'hams_room_type' => $type,
                'hams_room_class_id' => $class ? (int) $class : null,
                'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['number' => trans('hams/locations.room_exists', ['number' => $number])]);
        }
        $this->record($property, $id, 'Room created', null,
            ['floor' => $floor->name, 'number' => $number, 'name' => $name, 'type' => $type]
            + ($class ? ['class' => self::className((int) $class)] : []));

        return $id;
    }

    public function updateRoom(Request $request, int $room): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $request->merge(['name' => is_string($request->name) ? trim($request->name) : $request->name]);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(['in_service', 'out_of_service'])],
            'room_class_id' => HamsRoomClassController::rule($property),
        ], ['room_class_id.*' => trans('hams/room-classes.class_invalid')]);
        $floor = DB::transaction(function () use ($property, $room, $data): int {
            $old = $this->room($property, $room, true);
            $name = $data['name'] ?: $old->hams_room_number;
            $outOfService = $data['status'] === 'out_of_service';
            // A form without the class field (such as a quick status change) keeps the room's class.
            $class = ! array_key_exists('room_class_id', $data) ? $old->hams_room_class_id : (($data['room_class_id'] ?? null) ? (int) $data['room_class_id'] : null);
            $before = ['name' => $old->name, 'out_of_service' => (bool) $old->hams_out_of_service, 'class' => self::className($old->hams_room_class_id)];
            $after = ['name' => $name, 'out_of_service' => $outOfService, 'class' => self::className($class)];
            if ($before === $after) {
                return $old->parent_id;
            }
            DB::table('locations')->where('id', $room)
                ->update(['name' => $name, 'hams_out_of_service' => $outOfService, 'hams_room_class_id' => $class, 'updated_at' => now()]);
            $action = $before['out_of_service'] !== $outOfService ? ($outOfService ? 'Room set out of service' : 'Room returned to service')
                : ($before['name'] !== $name ? 'Room renamed' : 'Room class changed');
            $this->record($property, $room, $action, $before, $after);

            return $old->parent_id;
        });

        return $this->toFloor($floor, $room)->with('success', trans('hams/locations.room_saved'));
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
