<?php

namespace App\Http\Controllers;

use App\Enums\FileStorage;
use App\Helpers\HamsCatalog;
use App\Helpers\HamsPhotos;
use App\Helpers\HamsRepairs;
use App\Helpers\HamsRoomContents;
use App\Helpers\HamsRoomTypes;
use App\Helpers\HamsTime;
use App\Http\Traits\ResolvesHamsProperty;
use App\Models\Asset;
use App\Models\CustomFieldset;
use App\Models\Statuslabel;
use App\Models\User;
use App\Notifications\HamsModelRequestNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Asset registry of the signed-in user's property: Property Admins search it, Property Admins and Staff with
 * "Manage assets" register assets, and every HAMS role can view the assets placed in rooms.
 */
class HamsAssetController extends Controller
{
    use ResolvesHamsProperty;

    private const PER_PAGE = 25;

    /**
     * The full asset registry, for Property Admins only.
     */
    public function index(Request $request): View
    {
        return $this->listing($request, false, ['property']);
    }

    public function create(Request $request): View
    {
        $property = $this->managedProperty();
        // A fresh form starts without a photo held from an earlier, unfinished registration.
        if (! $request->session()->hasOldInput() && ($held = $request->session()->pull(self::HELD_PHOTO))) {
            Storage::disk('local')->delete($held['path']);
        }
        $rooms = DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')->whereNull('deleted_at');

        $room = is_numeric($request->query('room')) ? (clone $rooms)->where('hams_type', 'room')->where('id', $request->integer('room'))
            ->first(['id', 'hams_room_number', 'hams_room_class_id']) : null;

        // "Add" on a room's page arrives with the room and the asset chosen; anything typed before wins.
        if (! $request->session()->hasOldInput() && $request->hasAny(['room', 'model'])) {
            $this->logOtherPropertyLocation($property, $request->query('room'));
            $model = HamsCatalog::models($property)->where('models.id', $request->integer('model'))->first(['models.id', 'models.category_id']);
            $request->session()->now('_old_input', array_filter(['room_ids' => $room ? [(string) $room->id] : null, 'model_id' => $model ? (string) $model->id : null,
                'category_id' => $model ? (string) $model->category_id : null, 'area' => $request->query('area'),
                'department_id' => $model ? (string) (HamsCatalog::departments($property)[$model->category_id]->id ?? '') : null]));
        }

        return view('hams.assets.create', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            // Room first: with a room chosen, the page starts with what that room usually has.
            'room' => $room,
            'usual' => $room ? HamsRoomContents::of($property, collect([$room]))[$room->id]->where('wanted', '>', 0)->values() : collect(),
            'nextNumbers' => $this->lastNumbers($property),
            'suppliers' => self::supplierNames($property),
            ...self::modelChoices($property),
            'floors' => (clone $rooms)->where('hams_type', 'floor')->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']),
            'rooms' => $rooms->where('hams_type', 'room')->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key')
                ->get(['id', 'parent_id', 'hams_room_number', 'name', 'hams_out_of_service']),
            'departments' => HamsDepartmentController::choices($property)->orderBy('name')->get(['id', 'name', 'hams_code', 'hams_active']),
            'listRoute' => $this->listRoute(),
            'heldPhoto' => $request->session()->has(self::HELD_PHOTO),
        ]);
    }

    /**
     * Categories, their models and the models' spec fields, for the asset forms' model picker (TI2-181).
     *
     * @return array{categories: \Illuminate\Support\Collection, models: \Illuminate\Support\Collection, specSets: array<int, \Illuminate\Support\Collection>}
     */
    public static function modelChoices(int $property): array
    {
        $models = HamsCatalog::models($property)->leftJoin('manufacturers', 'manufacturers.id', '=', 'models.manufacturer_id')
            ->orderBy('categories.name')->orderBy('models.name')
            ->get(['models.id', 'models.name', 'models.category_id', 'models.fieldset_id', 'categories.name as type',
                'categories.hams_code as type_code', 'manufacturers.name as maker']);
        $specSets = [];
        foreach ($models->pluck('id', 'fieldset_id')->filter() as $fieldset => $model) {
            $specSets[$fieldset] = self::specFields($model);
        }

        return [
            'categories' => $models->unique('category_id')->map(fn ($model) => (object) ['id' => $model->category_id, 'name' => $model->type])->values(),
            'models' => $models,
            'specSets' => $specSets,
        ];
    }

    /**
     * Registers one asset per chosen room (FR-03); the system assigns each tag and the status "In use".
     * More than one room goes back to the form with a preview first, and is saved only once that preview is confirmed.
     */
    public function store(Request $request): RedirectResponse
    {
        $property = $this->managedProperty();
        $request->merge(array_map(fn ($value) => is_string($value) ? trim($value) : $value,
            $request->only('name', 'serial', 'old_label', 'notes', 'supplier', 'purchase_cost', 'order_number')));
        [$details, $specNames] = self::detailRules($request, $property, false);
        $data = $request->validate([
            // Required: the tag contains the department code (TI2-182).
            'department_id' => ['required', ...array_slice(HamsDepartmentController::rule($property, $request->input('department_id')), 1)],
            'room_ids' => ['required', 'array', 'max:'.self::MAX_ROOMS],
            'name' => ['nullable', 'string', 'max:255'],
            'serial' => ['nullable', 'string', 'max:191'],
            'old_label' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$details,
            // A cost alone gives no current value. Older assets can still be edited without it.
            'useful_life_years' => ['required_with:purchase_cost', ...$details['useful_life_years']],
        ], array_map('trans', self::MESSAGES + ['room_ids.*' => 'hams/assets.room_invalid', 'department_id.*' => 'hams/departments.invalid']), $specNames);
        $rooms = $this->chosenRooms($property, $data['room_ids']);
        if (count($rooms) > 1 && (($data['serial'] ?? '') !== '' || ($data['old_label'] ?? '') !== '')) {
            throw ValidationException::withMessages(['serial' => trans('hams/assets.serial_one_room')]);
        }
        self::ensureUniqueSerial($property, $data['serial'] ?? null);
        $prefix = $this->tagPrefix($property, (int) $data['department_id'], (int) $data['model_id']);

        $roomIds = $rooms->keys()->sort()->implode(',');
        // A photo held from a preview stays while the same form is sent again (even with other rooms); a new photo replaces it.
        $photo = $request->session()->pull(self::HELD_PHOTO);
        if ($photo && ($request->hasFile('photo') || ! $request->boolean('keep_photo'))) {
            Storage::disk('local')->delete($photo['path']);
            $photo = null;
        }
        if ($request->hasFile('photo')) {
            $clean = HamsPhotos::clean($request->file('photo'));
            $photo = ['path' => 'app/hams-photos/'.$request->file('photo')->hashName(), 'extension' => $request->file('photo')->extension()];
            Storage::disk('local')->put($photo['path'], $clean);
        }
        if (count($rooms) > 1 && $request->input('confirmed') !== $roomIds) {
            if ($photo) {
                $request->session()->put(self::HELD_PHOTO, $photo);
            }
            $tags = $this->nextTags($property, $prefix, count($rooms));

            return back()->withInput()->with('preview', [
                'rooms' => $roomIds,
                'rows' => $rooms->values()->map(fn ($room, $i) => ['room' => $room, 'tag' => $tags[$i]])->all(),
                'photo' => (bool) $photo,
            ]);
        }

        $photoContents = $photo && Storage::disk('local')->exists($photo['path']) ? Storage::disk('local')->get($photo['path']) : null;
        // The same form sent twice (two quick presses, a weak connection) registers once and shows the first tags again.
        $sent = 'hams-register-'.auth()->id().'-'.md5(serialize($request->except(['_token', 'photo'])));
        $tags = DB::transaction(function () use ($request, $property, $data, $rooms, $prefix, $photo, $photoContents, $sent) {
            DB::table('companies')->where('id', $property)->lockForUpdate()->value('id');
            if ($request->filled('form_token') && $saved = Cache::get($sent)) {
                return $saved;
            }
            $tags = $this->nextTags($property, $prefix, count($rooms), true);
            $status = self::inUseStatus();
            $details = self::detailColumns($property, $data);
            foreach ($rooms->keys()->values() as $i => $room) {
                $this->createAsset($property, [
                    'asset_tag' => $tags[$i], 'model_id' => $data['model_id'], 'status_id' => $status,
                    'hams_department_id' => $data['department_id'], 'location_id' => $room, 'rtd_location_id' => $room,
                    'hams_area' => ($data['area'] ?? null) ?: null,
                    'name' => ($data['name'] ?? null) ?: null, 'serial' => ($data['serial'] ?? null) ?: null,
                    'hams_old_label' => ($data['old_label'] ?? null) ?: null, 'notes' => ($data['notes'] ?? null) ?: null,
                    // Each asset gets its own copy, so replacing one asset's photo never removes another's.
                    'image' => $photoContents !== null ? self::savePhoto($photoContents, $photo['extension']) : null,
                ] + $details);
            }
            Cache::put($sent, $tags, now()->addHour());

            return $tags;
        });
        if ($photo) {
            Storage::disk('local')->delete($photo['path']);
        }

        $message = count($tags) === 1 ? trans('hams/assets.registered', ['tag' => $tags[0]])
            : trans('hams/assets.registered_many', ['count' => count($tags), 'first' => $tags[0], 'last' => end($tags)]);

        // Started from a room: back to what that room still lacks. Several rooms: their labels are the next step.
        return match (true) {
            count($tags) === 1 && $request->boolean('from_room') => to_route('hams.assets.create', ['room' => $rooms->keys()->first()])->with('success', $message),
            count($tags) === 1 => to_route($this->listRoute(), ['q' => $tags[0]])->with('success', $message),
            default => to_route('hams.assets.labels', ['rooms' => $rooms->keys()->all()])->with('success', $message),
        };
    }

    /**
     * Session key of the photo chosen on the register form, kept from the preview of several rooms to its confirmation.
     * shortcut: a preview that is never confirmed leaves its photo in storage/app/hams-photos; clear that folder if it grows.
     */
    private const HELD_PHOTO = 'hams_register_photo';

    /**
     * Fill rooms by room type (TI2-183): every guest room that still lacks something its room type usually has, with what
     * would be registered in it. A room where an asset was retired or moved out is listed but not ticked, because someone
     * already decided about that room. A room is worked out again when it is saved, so nothing is ever registered twice.
     */
    public function createByClass(): View
    {
        $property = $this->managedProperty();
        $rooms = $this->roomsToFill($property);
        $departments = HamsCatalog::departments($property);
        $types = $rooms->pluck('adds')->collapse()->unique('type_id')->sortBy('type');

        return view('hams.assets.create-by-class', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'rooms' => $rooms,
            'departmentOf' => $departments,
            'undecided' => $types->reject(fn (object $add) => isset($departments[$add->type_id]))->values(),
            'departments' => HamsDepartmentController::choices($property)->orderBy('name')->get(['id', 'name', 'hams_code', 'hams_active']),
            'suppliers' => self::supplierNames($property),
            'counts' => (object) [
                'classes' => HamsRoomClassController::classes($property)->count(),
                'rooms' => $this->guestRooms($property)->count(),
                'untyped' => $this->guestRooms($property)->whereNull('room.hams_room_class_id')->count(),
            ],
        ]);
    }

    /**
     * Registers what the ticked rooms still lack, whole rooms at a time and at most MAX_FILL_ASSETS assets per request.
     * public/hams/asset-form.js sends a few rooms at a time and shows the progress; without it, the page comes back with
     * the rooms that are left still ticked.
     */
    public function storeByClass(Request $request): RedirectResponse|JsonResponse
    {
        $property = $this->managedProperty();
        // Up to 500 assets are saved in one request, which can take close to PHP's usual 30 seconds. No limit (0) stays none.
        if (in_array((int) ini_get('max_execution_time'), range(1, 119), true)) {
            set_time_limit(120);
        }
        $request->merge(array_map(fn ($value) => is_string($value) ? trim($value) : $value, $request->only('supplier', 'order_number')));
        $chosen = array_map('intval', array_filter((array) $request->input('rooms', []), 'is_numeric'));
        array_map(fn (int $room) => $this->logOtherPropertyLocation($property, $room), $chosen);
        $data = $request->validate([
            'rooms' => ['required', 'array', 'max:5000'],
            'departments' => ['nullable', 'array'],
            'departments.*' => ['nullable', 'integer', Rule::in(HamsDepartmentController::choices($property)->pluck('id')->all())],
            ...Arr::only(self::detailRules($request, $property, false)[0], ['purchase_date', 'supplier', 'order_number']),
        ], array_map('trans', self::MESSAGES + ['rooms.*' => 'hams/room-classes.rooms_required', 'departments.*' => 'hams/departments.invalid']));

        $saved = DB::transaction(function () use ($property, $data, $chosen) {
            // One registration of a property at a time: a second press waits here, then finds nothing left to add.
            DB::table('companies')->where('id', $property)->lockForUpdate()->value('id');
            $rooms = $this->roomsToFill($property, $chosen);
            $this->saveDepartments($property, $rooms, array_filter($data['departments'] ?? []));
            [$assets, $done] = [0, 0];
            foreach ($rooms as $room) {
                if ($done > 0 && $assets + $room->count > self::MAX_FILL_ASSETS) {
                    break;
                }
                $assets += $room->count;
                $done++;
            }
            $this->fillRooms($property, $rooms->take($done), $data);

            return ['assets' => $assets, 'rooms' => $done, 'left' => $rooms->slice($done)->pluck('id')->values()->all()];
        });
        if ($request->expectsJson()) {
            return response()->json($saved);
        }
        $message = trans('hams/room-classes.registered', self::classCounts($saved['assets'], $saved['rooms']));

        return $saved['left']
            ? to_route('hams.assets.create-by-class')->withInput(['rooms' => $saved['left']] + $request->except('rooms'))
                ->with('success', $message.' '.trans_choice('hams/room-classes.fill_left', count($saved['left']), ['count' => count($saved['left'])]))
            : to_route('hams.assets.labels')->with('success', $saved['assets'] ? $message : trans('hams/room-classes.fill_nothing'));
    }

    /**
     * "6 assets" and "3 rooms" for the register-by-room-class messages.
     *
     * @return array{assets: string, rooms: string}
     */
    public static function classCounts(int $assets, int $rooms): array
    {
        return ['assets' => trans_choice('hams/room-classes.asset_count', $assets, ['count' => number_format($assets)]),
            'rooms' => trans_choice('hams/room-classes.room_count', $rooms, ['count' => number_format($rooms)])];
    }

    /** Most assets one request may register by room type; about 500 save in 10 seconds, well inside a request's time limit. */
    private const MAX_FILL_ASSETS = 500;

    private function guestRooms(int $property): \Illuminate\Database\Query\Builder
    {
        return DB::table('locations as room')->join('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->where('room.company_id', $property)->where('room.hams_type', 'room')->where('room.hams_room_type', 'guest_room')
            ->whereNull('room.deleted_at')->whereNull('floor.deleted_at');
    }

    /**
     * The guest rooms that lack something their room type usually has, in floor and room order.
     *
     * @param  array<int, int>|null  $only  room ids, or null for every room
     * @return \Illuminate\Support\Collection<int, \stdClass> id, hams_room_number, floor_id, floor, class, adds (type_id, type,
     *                                                        area, models), count and touched
     */
    private function roomsToFill(int $property, ?array $only = null): \Illuminate\Support\Collection
    {
        $rooms = $this->guestRooms($property)->join('hams_room_classes as class', 'class.id', '=', 'room.hams_room_class_id')
            ->when($only !== null, fn ($query) => $query->whereIn('room.id', $only))
            ->orderBy('floor.hams_sort_order')->orderBy('floor.name')->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->get(['room.id', 'room.hams_room_class_id', 'room.hams_room_number', 'floor.id as floor_id', 'floor.name as floor', 'class.name as class']);
        $contents = HamsRoomContents::of($property, $rooms);
        $retired = DB::table('assets')->join('status_labels', 'status_labels.id', '=', 'assets.status_id')->where('status_labels.archived', 1)->where('assets.hams_mistake', false)
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')->distinct()->pluck('assets.location_id')->flip();
        // A move is recorded with the names of its rooms, "Floor · Room".
        $movedOut = DB::table('hams_asset_history')->where('company_id', $property)->where('action', 'moved')->pluck('changes')
            ->map(fn (?string $changes) => json_decode($changes ?? 'null', true)['Room']['old'] ?? null)->filter()->flip();

        return $rooms->map(function (object $room) use ($contents, $retired, $movedOut) {
            $room->adds = $contents[$room->id]->where('to_add', '>', 0)
                ->map(fn (object $row) => (object) ['type_id' => $row->type_id, 'type' => $row->type, 'area' => $row->area, 'models' => array_slice($row->models, -$row->to_add)])->values();
            $room->count = (int) $room->adds->sum(fn (object $add) => count($add->models));
            $room->touched = isset($retired[$room->id]) || isset($movedOut[$room->floor.' · '.$room->hams_room_number]);

            return $room;
        })->where('count', '>', 0)->values();
    }

    /**
     * Keeps the department chosen for a type that had none, and refuses the registration while one is still missing.
     *
     * @param  array<int|string, mixed>  $chosen  type id => department id
     */
    private function saveDepartments(int $property, \Illuminate\Support\Collection $rooms, array $chosen): void
    {
        $departments = HamsCatalog::departments($property);
        foreach ($rooms->pluck('adds')->collapse()->unique('type_id') as $add) {
            if (isset($departments[$add->type_id])) {
                continue;
            }
            if (! isset($chosen[$add->type_id])) {
                throw ValidationException::withMessages(['departments' => trans('hams/room-classes.fill_department', ['type' => $add->type])]);
            }
            HamsCatalog::setDepartment($property, $add->type_id, (int) $chosen[$add->type_id]);
        }
    }

    /** @param  array<string, mixed>  $data  the purchase details shared by every asset */
    private function fillRooms(int $property, \Illuminate\Support\Collection $rooms, array $data): void
    {
        $departments = HamsCatalog::departments($property);
        $plan = $rooms->flatMap(fn (object $room) => $room->adds->flatMap(fn (object $add) => array_map(
            fn (int $model) => (object) ['room' => $room->id, 'model' => $model, 'area' => $add->area, 'department' => $departments[$add->type_id]->id], $add->models)));
        $prefixes = [];
        foreach ($plan as $row) {
            if (! isset($prefixes[$row->model])) {
                // Spec fields that must be filled in cannot be given for many assets at once.
                if (self::specFields($row->model)->contains(fn ($field) => (bool) data_get($field, 'pivot.required'))) {
                    throw ValidationException::withMessages(['rooms' => trans('hams/room-classes.needs_specs', ['model' => DB::table('models')->where('id', $row->model)->value('name')])]);
                }
                $prefixes[$row->model] = $this->tagPrefix($property, $row->department, $row->model);
            }
        }
        $tags = $plan->countBy(fn (object $row) => $prefixes[$row->model])->map(fn (int $count, string $prefix) => $this->nextTags($property, $prefix, $count, true))->all();
        $status = self::inUseStatus();
        $details = [];
        foreach ($plan as $row) {
            $details[$row->model] ??= self::detailColumns($property, ['model_id' => $row->model] + $data);
            $this->createAsset($property, ['asset_tag' => array_shift($tags[$prefixes[$row->model]]), 'model_id' => $row->model, 'status_id' => $status,
                'hams_department_id' => $row->department, 'location_id' => $row->room, 'rtd_location_id' => $row->room, 'hams_area' => $row->area] + $details[$row->model]);
        }
    }

    /**
     * Registers one asset outside the register form, with the next tag of its department and type. Call it in a transaction.
     *
     * @param  array<string, mixed>  $columns
     */
    public function registerOne(int $property, int $model, int $department, int $room, array $columns, ?UploadedFile $photo, ?string $reason): Asset
    {
        return $this->createAsset($property, $columns + ['asset_tag' => $this->nextTags($property, $this->tagPrefix($property, $department, $model), 1, true)[0],
            'model_id' => $model, 'status_id' => self::inUseStatus(), 'hams_department_id' => $department, 'location_id' => $room, 'rtd_location_id' => $room,
        ] + ($photo ? ['image' => self::savePhoto(HamsPhotos::clean($photo), $photo->extension())] : []), $reason);
    }

    /** Saves one new asset of the property in "In use" and records it in the asset's history. */
    private function createAsset(int $property, array $columns, ?string $reason = null): Asset
    {
        $asset = new Asset;
        $asset->forceFill($columns + ['company_id' => $property, 'created_by' => auth()->id()]);
        if (! $asset->save()) {
            throw ValidationException::withMessages($asset->getErrors()->toArray());
        }
        HamsAssetRecordController::record($property, $asset->id, 'registered', null, $asset->asset_tag, $reason);

        return $asset;
    }

    /** Most rooms one registration may cover, so one request cannot create an unbounded number of assets. */
    private const MAX_ROOMS = 200;

    /**
     * The chosen rooms, keyed by id, with "Floor · Room" labels. Any id that is not a room of this property
     * (a floor, an unknown id, another property's room, which is logged) refuses the whole registration.
     *
     * @param  array<mixed>  $ids
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function chosenRooms(int $property, array $ids): \Illuminate\Support\Collection
    {
        $ids = collect($ids)->map(fn ($id) => is_numeric($id) ? (int) $id : 0)->unique();
        $ids->each(fn ($id) => $this->logOtherPropertyLocation($property, $id));
        $rooms = DB::table('locations as room')->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->where('room.company_id', $property)->where('room.hams_type', 'room')->whereNull('room.deleted_at')
            ->whereIn('room.id', $ids->filter()->all())
            ->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->get(['room.id', 'room.hams_room_number', 'floor.name as floor'])
            ->mapWithKeys(fn ($room) => [$room->id => trim($room->floor.' · '.$room->hams_room_number, ' ·')]);
        if ($rooms->isEmpty() || $rooms->count() !== $ids->count()) {
            throw ValidationException::withMessages(['room_ids' => trans('hams/assets.room_invalid')]);
        }

        return $rooms;
    }

    /** The status every new asset starts with; created once if the Super Admin has not added it. */
    private static function inUseStatus(): int
    {
        return Statuslabel::where('archived', 0)->where('name', 'In use')->value('id')
            ?? Statuslabel::forceCreate(['name' => 'In use', 'deployable' => 1, 'pending' => 0, 'archived' => 0,
                'created_by' => auth()->id()])->id;
    }

    /** Property Admins return to the registry; Staff, who have no registry, to Room assets. */
    private function listRoute(): string
    {
        return auth()->user()->hamsRole() === 'property' ? 'hams.assets.index' : 'hams.assets.rooms';
    }

    public function requestModelForm(): View
    {
        $property = $this->managedProperty();

        return view('hams.assets.request-model', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
        ]);
    }

    /**
     * "Request a model": the shared model list is kept by the Super Admin, so a missing model is asked for by email.
     */
    public function requestModel(Request $request): RedirectResponse
    {
        $property = $this->managedProperty();
        $data = $request->validate([
            'model' => ['required', 'string', 'max:150'],
            'maker' => ['nullable', 'string', 'max:100'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);
        // Super Admins belong to no property, so the company scope of the signed-in user would hide them.
        $admins = User::withoutGlobalScope(\App\Models\CompanyableScope::class)->where('activated', 1)->whereNotNull('email')->where('email', '!=', '')
            ->whereHas('groups', fn ($group) => $group->where('name', 'Super Admin'))->get();
        if ($admins->isEmpty()) {
            return back()->withInput()->withErrors(['model' => trans('hams/assets.request_no_admin')]);
        }
        Notification::send($admins, new HamsModelRequestNotification(
            DB::table('companies')->where('id', $property)->value('name'), auth()->user()->display_name, $data));

        return to_route('hams.assets.create')->with('success', trans('hams/assets.request_sent'));
    }

    /**
     * "Property-Department-Type-", the start of a new tag (TI2-182), e.g. HBR-ENG-AC-. The model's asset type must have
     * a code, which the Super Admin sets on Asset types; without one the asset cannot be registered.
     */
    private function tagPrefix(int $property, int $department, int $model): string
    {
        $type = DB::table('models')->join('categories', 'categories.id', '=', 'models.category_id')
            ->where('models.id', $model)->first(['categories.name', 'categories.hams_code']);
        if (! $type?->hams_code) {
            throw ValidationException::withMessages(['model_id' => trans('hams/departments.types.needs_code', ['type' => $type?->name])]);
        }

        return implode('-', [DB::table('companies')->where('id', $property)->value('property_code'),
            DB::table('departments')->where('id', $department)->value('hams_code'), $type->hams_code]).'-';
    }

    /**
     * The next $count tags after $prefix: each property, department and type counts on its own, four digits,
     * e.g. HBR-ENG-AC-0042. With $lock, the property row is locked so two registrations never get the same number.
     *
     * @return array<int, string>
     */
    private function nextTags(int $property, string $prefix, int $count = 1, bool $lock = false): array
    {
        if ($lock) {
            DB::table('companies')->where('id', $property)->lockForUpdate()->value('id');
        }
        // Soft-deleted assets count too, so a tag is never handed out twice. Parsed in PHP to work on every driver.
        $last = DB::table('assets')->where('asset_tag', 'like', addcslashes($prefix, '%_\\').'%')->pluck('asset_tag')
            ->map(fn ($tag) => substr($tag, strlen($prefix)))
            ->filter(fn ($number) => ctype_digit($number))
            ->map(fn ($number) => (int) $number)
            ->max() ?? 0;

        return array_map(fn ($number) => $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT), range($last + 1, $last + $count));
    }

    /**
     * The highest number used so far for each "DEPT-TYPE" of the property, so the form can show the next tag.
     * Older tags without a department and type (e.g. HBR-00001) are left out; they keep their numbers.
     *
     * @return array<string, int>
     */
    private function lastNumbers(int $property): array
    {
        $prefix = DB::table('companies')->where('id', $property)->value('property_code').'-';
        $numbers = [];
        foreach (DB::table('assets')->where('asset_tag', 'like', addcslashes($prefix, '%_\\').'%')->pluck('asset_tag') as $tag) {
            if ($parts = self::tagParts($prefix, $tag)) {
                $key = $parts['department'].'-'.$parts['type'];
                $numbers[$key] = max($numbers[$key] ?? 0, (int) $parts['number']);
            }
        }

        return $numbers;
    }

    /**
     * The parts of a PROPERTY-DEPT-TYPE-NUMBER tag, or null for older tags like HBR-00007. $prefix is "PROPERTY-":
     * property codes may contain hyphens themselves (AEON-MNL), so the tag is read after it.
     *
     * @return array{property: string, department: string, type: string, number: string}|null
     */
    public static function tagParts(string $prefix, string $tag): ?array
    {
        if (! str_starts_with($tag, $prefix) || ! preg_match('/^([A-Z]{2,4})-([A-Z]{2,4})-(\d+)$/', substr($tag, strlen($prefix)), $parts)) {
            return null;
        }

        return ['property' => substr($prefix, 0, -1), 'department' => $parts[1], 'type' => $parts[2], 'number' => $parts[3]];
    }

    /** Validation messages shared by registration and editing; none of them names another property. */
    public const MESSAGES = [
        'model_id.*' => 'hams/assets.model_invalid',
        'category_id.*' => 'hams/assets.category_invalid',
        'useful_life_years.required_with' => 'hams/assets.useful_life_required',
        'useful_life_years.*' => 'hams/assets.useful_life_invalid',
        'photo.*' => 'hams/assets.photo_invalid',
        'installed_on.after_or_equal' => 'hams/assets.installed_before_purchase',
        'status_id.*' => 'hams/assets.status_invalid',
        'room_id.*' => 'hams/assets.room_invalid',
        'area.*' => 'hams/room-classes.area_invalid',
    ];

    /** Statuses an asset can be given directly; archived ones (Retired) only come from the Retire action. */
    public static function statuses()
    {
        return DB::table('status_labels')->whereNull('deleted_at')->where('archived', 0);
    }

    /**
     * The asset form's details shared by registration and editing (TI2-181): the category the model is picked from,
     * purchase details within Snipe-IT's own limits for assets, a photo, and the chosen model's spec fields.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} the rules, and the spec fields' names for messages
     */
    public static function detailRules(Request $request, int $property, bool $purchaseDateRequired): array
    {
        $category = is_numeric($request->input('category_id')) ? (int) $request->input('category_id') : 0;
        $rules = [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where(fn ($q) => $q->whereIn('id', HamsCatalog::types($property)->select('categories.id')))],
            // The model must be one of the chosen category's.
            'model_id' => [...self::modelRule($property), Rule::exists('models', 'id')->where('category_id', $category)],
            'purchase_date' => [$purchaseDateRequired ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.HamsTime::today()],
            'purchase_cost' => ['nullable', 'numeric', 'gte:0', 'max:99999999999999999.99'],
            'useful_life_years' => ['nullable', 'integer', 'between:1,50'],
            'supplier' => ['nullable', 'string', 'max:255'],
            'warranty_months' => ['nullable', 'integer', 'between:0,240'],
            'order_number' => ['nullable', 'string', 'max:191'],
            'installed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.HamsTime::today(), ...($request->filled('purchase_date') ? ['after_or_equal:purchase_date'] : [])],
            'area' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::PHOTO_KB],
        ];
        $names = [];
        $fieldset = self::specFieldset($request->input('model_id'));
        $specRules = $fieldset?->validation_rules() ?? [];
        foreach (self::specFields($request->input('model_id')) as $field) {
            // Uniqueness needs the saved asset, so Snipe-IT checks it when the asset is saved.
            $rules[$field->db_column] = array_values(array_filter($specRules[$field->db_column] ?? ['nullable'], fn ($rule) => $rule !== 'unique_undeleted'));
            if ($field->element === 'listbox') {
                // Snipe-IT does not check that a list value is one of the field's own options.
                $rules[$field->db_column][] = Rule::in(array_keys($field->formatFieldValuesAsArray()));
            }
            $names[$field->db_column] = $field->name;
        }

        return [$rules, $names];
    }

    /** Largest photo, in kilobytes. */
    public const PHOTO_KB = 5120;

    /** The chosen model's Snipe-IT custom fieldset, if it has one. */
    private static function specFieldset(mixed $model): ?CustomFieldset
    {
        $fieldset = is_numeric($model) ? DB::table('models')->where('id', (int) $model)->value('fieldset_id') : null;

        return $fieldset ? CustomFieldset::with('fields')->find($fieldset) : null;
    }

    /**
     * The model's spec fields (Snipe-IT custom fields). Encrypted ones are left out: Snipe-IT shows them to admins only.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\CustomField>
     */
    public static function specFields(mixed $model): \Illuminate\Support\Collection
    {
        return collect(self::specFieldset($model)?->fields)->reject(fn ($field) => (bool) $field->field_encrypted)->values();
    }

    /**
     * The asset columns for validated details. A supplier name not used before is added for this property only.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function detailColumns(int $property, array $data, ?int $currentSupplier = null): array
    {
        $blank = fn (string $field) => ($data[$field] ?? '') === '' || ($data[$field] ?? []) === [];
        // The asset's own supplier stays when its name is unchanged, even one shared by every property.
        $kept = $blank('supplier') || ! $currentSupplier ? null : DB::table('suppliers')->where('id', $currentSupplier)->whereNull('deleted_at')
            ->whereRaw('lower(name) = ?', [mb_strtolower($data['supplier'])])->value('id');
        $supplier = $blank('supplier') ? null : $kept ?? DB::table('suppliers')->where('hams_company_id', $property)->whereNull('deleted_at')
            ->whereRaw('lower(name) = ?', [mb_strtolower($data['supplier'])])->value('id');
        if (! $blank('supplier') && ! $supplier) {
            // Inserted directly: Snipe-IT's own rule wants supplier names unique across every property.
            $supplier = DB::table('suppliers')->insertGetId(['name' => $data['supplier'], 'hams_company_id' => $property,
                'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $columns = [
            'purchase_date' => $blank('purchase_date') ? null : $data['purchase_date'],
            'purchase_cost' => $blank('purchase_cost') ? null : $data['purchase_cost'],
            'hams_useful_life_years' => $blank('useful_life_years') ? null : (int) $data['useful_life_years'],
            'warranty_months' => $blank('warranty_months') ? null : (int) $data['warranty_months'],
            'supplier_id' => $supplier ? (int) $supplier : null,
            'order_number' => $blank('order_number') ? null : $data['order_number'],
            'hams_installed_on' => $blank('installed_on') ? null : $data['installed_on'],
        ];
        foreach (self::specFields($data['model_id']) as $field) {
            $value = $data[$field->db_column] ?? null;
            // Checkbox fields send a list; Snipe-IT keeps it as one comma-separated value.
            $columns[$field->db_column] = $blank($field->db_column) ? null : (is_array($value) ? implode(', ', $value) : $value);
        }

        return $columns;
    }

    /** Saves a photo where Snipe-IT keeps asset images, so its own pages show it too, and returns the file name. */
    public static function savePhoto(string $contents, string $extension): string
    {
        $name = 'hams-'.Str::random(24).'.'.$extension;
        Storage::disk('public')->put(FileStorage::Assets->publicPath().$name, $contents);

        return $name;
    }

    /** The property's supplier names, suggested on the asset forms. */
    public static function supplierNames(int $property)
    {
        return DB::table('suppliers')->where('hams_company_id', $property)->whereNull('deleted_at')->orderBy('name')->pluck('name');
    }

    /** @return array<int, mixed> */
    public static function modelRule(int $property): array
    {
        return ['required', 'integer', Rule::exists('models', 'id')->where(fn ($q) => $q->whereIn('id', HamsCatalog::models($property)->select('models.id')))];
    }

    /** @return array<int, mixed> */
    public static function statusRule(): array
    {
        return ['required', 'integer', Rule::exists('status_labels', 'id')->where(fn ($q) => $q->whereNull('deleted_at')->where('archived', 0))];
    }

    /**
     * A room of another property gets the same answer as a room that does not exist.
     *
     * @return array<int, mixed>
     */
    public static function roomRule(int $property): array
    {
        return ['required', 'integer', Rule::exists('locations', 'id')->where(fn ($q) => $q->where('company_id', $property)
            ->where('hams_type', 'room')->whereNull('deleted_at'))];
    }

    /**
     * Serials are unique within the property, ignoring case; the message never names another property.
     * Called after validate(), so $serial is already a string or null.
     */
    public static function ensureUniqueSerial(int $property, ?string $serial, ?int $ignoreAsset = null): void
    {
        if ($serial && DB::table('assets')->where('company_id', $property)->whereNull('deleted_at')
            ->when($ignoreAsset, fn ($q, $id) => $q->where('id', '!=', $id))
            ->whereRaw('LOWER(serial) = ?', [mb_strtolower($serial)])->exists()) {
            throw ValidationException::withMessages(['serial' => trans('hams/assets.serial_taken')]);
        }
    }

    /**
     * The same list limited to assets placed in a room (the Staff "Room assets" page).
     */
    public function rooms(Request $request): View
    {
        return $this->listing($request, true);
    }

    /**
     * @param  array<int, string>  $roles  HAMS roles allowed to open the page
     */
    private function listing(Request $request, bool $roomsOnly, array $roles = ['property', 'staff', 'maintenance']): View
    {
        $property = $this->propertyId($roles);
        $filters = [
            'floor' => $request->integer('floor') ?: null,
            'room' => $request->integer('room') ?: null,
            'type' => $request->integer('type') ?: null,
            'status' => $request->integer('status') ?: null,
            'department' => $request->integer('department') ?: null,
            'state' => in_array($request->input('state'), HamsRepairs::STATES, true) ? $request->input('state') : null,
            // ?q[]=x arrives as an array; anything but a string means no search.
            'q' => is_string($request->input('q')) ? trim(preg_replace('/\s+/', ' ', mb_substr($request->input('q'), 0, 100))) : '',
        ];
        // A scanned label in the search box: look for that asset's tag.
        if ($scanned = HamsFindController::scannedAsset($filters['q'])) {
            $filters['q'] = (string) DB::table('assets')->where('company_id', $property)->where('id', $scanned)->value('asset_tag') ?: $filters['q'];
        }
        $this->logOtherPropertyLocation($property, $filters['floor']);
        $this->logOtherPropertyLocation($property, $filters['room']);

        // "room 301" is a search for 301: the word only says what the number is.
        $search = preg_replace('/\broom (?=\S*\d)/iu', '', $filters['q']);
        $words = array_values(array_unique(array_filter(explode(' ', $search), fn (string $word) => $word !== '')));
        // The whole search too, for a room number with a space in it.
        $roomKeys = array_map([HamsLocationController::class, 'roomKey'], [$search, ...$words]);

        $found = DB::table('assets')
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')->where('assets.hams_mistake', false)
            // Rooms and floors of other properties never join, so their ids simply match nothing.
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')
                ->where('room.hams_type', 'room')->where('room.company_id', $property))
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->leftJoin('departments', 'departments.id', '=', 'assets.hams_department_id')
            ->tap(fn ($query) => HamsRepairs::join($query, $property))
            ->when($roomsOnly, fn ($query) => $query->whereNotNull('room.id'))
            ->when($filters['floor'], fn ($query, $id) => $query->where('floor.id', $id))
            ->when($filters['room'], fn ($query, $id) => $query->where('room.id', $id))
            ->when($filters['type'], fn ($query, $id) => $query->where('categories.id', $id))
            ->when($filters['department'], fn ($query, $id) => $query->where('assets.hams_department_id', $id))
            ->when($filters['status'], fn ($query, $id) => $query->where('assets.status_id', $id))
            // Every word must be in one of these fields, or be the exact room number; that room's assets come first.
            ->when($words, fn ($query) => $query->where(function ($match) use ($words, $roomKeys) {
                $match->where('room.hams_room_key', $roomKeys[0])->orWhere(function ($all) use ($words) {
                    foreach ($words as $word) {
                        $all->where(function ($any) use ($word) {
                            $any->where('room.hams_room_key', HamsLocationController::roomKey($word));
                            foreach (['assets.asset_tag', 'assets.serial', 'assets.hams_old_label', 'assets.name', 'models.name', 'categories.name'] as $column) {
                                $any->orWhereRaw("REPLACE($column, ' ', '') LIKE ?", ['%'.addcslashes($word, '%_\\').'%']);
                            }
                        });
                    }
                });
            }));
        // How many each chip would show, under the other filters.
        $never = fn ($query) => $query->whereNull('latest.asset_id')->whereNotNull('room.id')->where(fn ($q) => $q->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0));
        $counts = DB::query()->fromSub((clone $found)->selectRaw(HamsRepairs::state().' as state'), 'found')->groupBy('state')->selectRaw('state, count(*) as total')->pluck('total', 'state');
        $counts['all'] = $counts->except('retired')->sum();
        $counts['never'] = $never(clone $found)->count();

        $sorts = ['room' => null, 'asset' => 'COALESCE('.DB::getTablePrefix().'assets.name, '.DB::getTablePrefix().'models.name)', 'type' => DB::getTablePrefix().'categories.name', 'waiting' => HamsRepairs::since()];
        $sort = array_key_exists((string) $request->query('sort'), $sorts) ? $request->query('sort') : null;
        $down = $request->query('dir') === 'desc';
        $assets = $found
            // Retired assets are hidden unless asked for.
            ->when($filters['state'] === 'never', $never)
            ->when($filters['state'] && $filters['state'] !== 'never', fn ($query) => $query->whereRaw(HamsRepairs::state().' = ?', [$filters['state']]))
            ->when(! $filters['state'] && ! $filters['status'], fn ($query) => $query->where(fn ($q) => $q->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0)))
            // A searched room's own assets come first.
            ->when($words && ! $sort, fn ($query) => $query->orderByRaw('CASE WHEN room.hams_room_key IN ('.implode(',', array_fill(0, count($roomKeys), '?')).') THEN 0 ELSE 1 END', $roomKeys))
            // What waits for a repair: urgent first, then the longest.
            ->when(! $sort && in_array($filters['state'], ['send', 'repair', 'missing'], true), fn ($query) => $query->orderByRaw('COALESCE('.DB::getTablePrefix().'fix.urgent, 0) DESC')->orderByRaw(HamsRepairs::since()))
            ->when($sort && $sorts[$sort], fn ($query) => $query->orderByRaw($sorts[$sort].($down ? ' DESC' : ' ASC')))
            // Unplaced assets last; then floor order, room in natural order (shorter numbers first), tag.
            ->orderByRaw('floor.id IS NULL')->orderBy('floor.hams_sort_order', $sort === 'room' && $down ? 'desc' : 'asc')->orderBy('floor.name')
            ->orderByRaw('LENGTH(room.hams_room_key)'.($sort === 'room' && $down ? ' DESC' : ''))->orderBy('room.hams_room_key', $sort === 'room' && $down ? 'desc' : 'asc')
            ->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')->orderBy('assets.id')
            ->select([
                'assets.id', 'assets.asset_tag', 'assets.serial', 'assets.hams_old_label', 'assets.name',
                'models.name as model', 'categories.name as type', 'status_labels.name as status', 'departments.name as department',
                'status_labels.archived as retired', 'status_labels.deployable', 'status_labels.pending', 'room.hams_room_number as room', 'room.name as room_name',
                'floor.name as floor', ...HamsRepairs::columns(),
            ])
            ->paginate(self::PER_PAGE)->withQueryString();

        // An asset page's link back opens the list as it was left.
        $request->session()->put('hams.asset_list', $request->fullUrl());
        $locations = DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')->whereNull('deleted_at');

        return view('hams.assets.index', [
            'counts' => $counts,
            'sort' => $sort,
            'down' => $down,
            'departments' => HamsDepartmentController::choices($property, $filters['department'])->orderBy('name')->get(['id', 'name']),
            'page' => $roomsOnly ? 'rooms' : 'registry',
            // Property Admins and Staff with "Manage assets" open an asset to edit or move it.
            'canManage' => $this->canManageAssets(),
            'pageRoute' => $roomsOnly ? 'hams.assets.rooms' : 'hams.assets.index',
            'assets' => $assets,
            'filters' => $filters,
            'floors' => (clone $locations)->where('hams_type', 'floor')->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']),
            'rooms' => $locations->where('hams_type', 'room')->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key')
                ->get(['id', 'parent_id', 'hams_room_number', 'name']),
            'types' => HamsCatalog::types($property)->orderBy('name')->get(['id', 'name']),
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
        ]);
    }
}
