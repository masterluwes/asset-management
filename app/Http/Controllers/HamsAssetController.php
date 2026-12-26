<?php

namespace App\Http\Controllers;

use App\Enums\FileStorage;
use App\Helpers\HamsCatalog;
use App\Helpers\HamsRoomTypes;
use App\Helpers\HamsTime;
use App\Http\Traits\ResolvesHamsProperty;
use App\Models\Asset;
use App\Models\CustomFieldset;
use App\Models\Statuslabel;
use App\Models\User;
use App\Notifications\HamsModelRequestNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

        // "Add" on a room's page arrives with the room and the asset chosen; anything typed before wins.
        if (! $request->session()->hasOldInput() && $request->hasAny(['room', 'model'])) {
            $this->logOtherPropertyLocation($property, $request->query('room'));
            $model = HamsCatalog::models($property)->where('models.id', $request->integer('model'))->first(['models.id', 'models.category_id']);
            $room = (clone $rooms)->where('hams_type', 'room')->where('id', $request->integer('room'))->value('id');
            $request->session()->now('_old_input', array_filter(['room_ids' => $room ? [(string) $room] : null, 'model_id' => $model ? (string) $model->id : null,
                'category_id' => $model ? (string) $model->category_id : null, 'area' => $request->query('area'),
                'department_id' => $model ? (string) (HamsCatalog::departments($property)[$model->category_id]->id ?? '') : null]));
        }

        return view('hams.assets.create', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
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
        [$details, $specNames] = self::detailRules($request, $property, true);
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
            $photo = ['path' => $request->file('photo')->store('app/hams-photos', 'local'), 'extension' => $request->file('photo')->extension()];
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
        $tags = DB::transaction(function () use ($property, $data, $rooms, $prefix, $photo, $photoContents) {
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

            return $tags;
        });
        if ($photo) {
            Storage::disk('local')->delete($photo['path']);
        }

        return to_route($this->listRoute(), count($tags) === 1 ? ['q' => $tags[0]] : [])->with('success', count($tags) === 1
            ? trans('hams/assets.registered', ['tag' => $tags[0]])
            : trans('hams/assets.registered_many', ['count' => count($tags), 'first' => $tags[0], 'last' => end($tags)]));
    }

    /**
     * Session key of the photo chosen on the register form, kept from the preview of several rooms to its confirmation.
     * shortcut: a preview that is never confirmed leaves its photo in storage/app/hams-photos; clear that folder if it grows.
     */
    private const HELD_PHOTO = 'hams_register_photo';

    /**
     * Register by room class (TI2-183): pick a class, and every floor with rooms of that class is ticked; floors with
     * none are marked "no rooms". Everything the class holds is then registered in each of those rooms after a preview.
     */
    public function createByClass(Request $request): View
    {
        $property = $this->managedProperty();
        $classes = HamsRoomClassController::classes($property)->orderBy('name')->get(['id', 'name']);
        $chosen = is_scalar(old('room_class_id', $request->query('class'))) ? (int) old('room_class_id', $request->query('class')) : 0;
        $class = $classes->firstWhere('id', $chosen);

        return view('hams.assets.create-by-class', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'classes' => $classes,
            'class' => $class,
            'items' => $class ? HamsRoomClassController::items([$class->id]) : collect(),
            'floors' => DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->whereNull('deleted_at')
                ->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']),
            'roomCounts' => $class ? $this->classRooms($property, $class->id)->groupBy('parent_id')->map->count() : collect(),
            'departments' => HamsDepartmentController::choices($property)->orderBy('name')->get(['id', 'name', 'hams_code', 'hams_active']),
            'suppliers' => self::supplierNames($property),
        ]);
    }

    public function storeByClass(Request $request): RedirectResponse
    {
        $property = $this->managedProperty();
        // Up to 500 assets are saved in one request, which can take close to PHP's usual 30 seconds. No limit (0) stays none.
        if ((int) ini_get('max_execution_time') > 0) {
            set_time_limit(120);
        }
        $request->merge(array_map(fn ($value) => is_string($value) ? trim($value) : $value, $request->only('supplier', 'order_number')));
        $floorIds = array_filter((array) $request->input('floor_ids', []), 'is_numeric');
        array_map(fn ($floor) => $this->logOtherPropertyLocation($property, $floor), $floorIds);
        $data = $request->validate([
            'room_class_id' => ['required', 'integer', Rule::in(HamsRoomClassController::classes($property)->pluck('id')->all())],
            'floor_ids' => ['required', 'array', 'max:'.self::MAX_ROOMS],
            'department_id' => ['required', ...array_slice(HamsDepartmentController::rule($property, $request->input('department_id')), 1)],
            ...Arr::only(self::detailRules($request, $property, true)[0], ['purchase_date', 'supplier', 'order_number']),
        ], array_map('trans', self::MESSAGES + ['room_class_id.*' => 'hams/room-classes.class_invalid',
            'floor_ids.*' => 'hams/room-classes.floors_required', 'department_id.*' => 'hams/departments.invalid']));

        $items = HamsRoomClassController::items([(int) $data['room_class_id']]);
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['room_class_id' => trans('hams/room-classes.class_empty')]);
        }
        foreach ($items as $item) {
            // Spec fields that must be filled in cannot be given for many assets at once.
            if (self::specFields($item->model_id)->contains(fn ($field) => (bool) data_get($field, 'pivot.required'))) {
                throw ValidationException::withMessages(['room_class_id' => trans('hams/room-classes.needs_specs', ['model' => $item->model])]);
            }
        }
        $rooms = $this->classRooms($property, (int) $data['room_class_id'])->whereIn('parent_id', array_map('intval', $floorIds))->values();
        if ($rooms->isEmpty()) {
            throw ValidationException::withMessages(['floor_ids' => trans('hams/room-classes.floors_required')]);
        }
        $count = $rooms->count() * $items->sum('quantity');
        if ($count > self::MAX_CLASS_ASSETS) {
            throw ValidationException::withMessages(['floor_ids' => trans('hams/room-classes.too_many', ['count' => $count, 'max' => self::MAX_CLASS_ASSETS])]);
        }
        $prefixes = $items->mapWithKeys(fn ($item) => [$item->model_id => $this->tagPrefix($property, (int) $data['department_id'], (int) $item->model_id)]);
        // Each room gets every model the class holds, as many as its quantity, in room order.
        $plan = $rooms->flatMap(fn ($room) => $items->flatMap(fn ($item) => array_fill(0, (int) $item->quantity, ['room' => $room, 'model' => (int) $item->model_id, 'area' => $item->area])));
        $tagged = fn (bool $lock) => $this->tagPlan($property, $plan, $prefixes, $lock);
        // Everything the preview showed: each room, model and tag, plus the department and purchase details.
        $fingerprint = fn ($rows) => hash('sha256', json_encode([Arr::only($data, ['room_class_id', 'department_id', 'purchase_date', 'supplier', 'order_number']),
            $rows->map(fn ($row) => [$row['room']->id, $row['model'], $row['area'], $row['tag']])->all()]));
        $confirmed = $request->input('confirmed');

        // Checked again inside the save, with the tags locked: anything different from the preview (another press of
        // Register, a changed class or field) saves nothing and shows a new preview.
        $saved = is_string($confirmed) && DB::transaction(function () use ($property, $data, $tagged, $fingerprint, $confirmed) {
            $rows = $tagged(true);
            if (! hash_equals($fingerprint($rows), $confirmed)) {
                return false;
            }
            $status = self::inUseStatus();
            $details = [];
            foreach ($rows as $row) {
                $details[$row['model']] ??= self::detailColumns($property, ['model_id' => $row['model']] + $data);
                $this->createAsset($property, [
                    'asset_tag' => $row['tag'], 'model_id' => $row['model'], 'status_id' => $status, 'hams_department_id' => $data['department_id'],
                    'location_id' => $row['room']->id, 'rtd_location_id' => $row['room']->id,
                    'hams_area' => $row['area'],
                ] + $details[$row['model']]);
            }

            return true;
        });
        if (! $saved) {
            $rows = $tagged(false);

            return back()->withInput()->with('classPreview', [
                'token' => $fingerprint($rows),
                'changed' => is_string($confirmed),
                'rooms' => $rooms->count(),
                'assets' => $plan->count(),
                'floors' => $rows->groupBy(fn ($row) => $row['room']->floor)
                    ->map(fn ($floorRows) => $floorRows->groupBy(fn ($row) => $row['room']->hams_room_number)->map(fn ($roomRows) => $roomRows->pluck('tag')->all())->all())->all(),
            ]);
        }

        return to_route('hams.assets.index')->with('success', trans('hams/room-classes.registered', self::classCounts($plan->count(), $rooms->count())));
    }

    /**
     * "6 assets" and "3 rooms" for the register-by-room-class messages.
     *
     * @return array{assets: string, rooms: string}
     */
    public static function classCounts(int $assets, int $rooms): array
    {
        return ['assets' => trans_choice('hams/room-classes.asset_count', $assets, ['count' => $assets]),
            'rooms' => trans_choice('hams/room-classes.room_count', $rooms, ['count' => $rooms])];
    }

    /** Most assets one registration by room class may create; about 500 save in 10 seconds, well inside a request's time limit. */
    private const MAX_CLASS_ASSETS = 500;

    /** The property's rooms of a class, with their floor's name, in floor and room order. */
    private function classRooms(int $property, int $class): \Illuminate\Support\Collection
    {
        return DB::table('locations as room')->join('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->where('room.company_id', $property)->where('room.hams_type', 'room')->whereNull('room.deleted_at')->whereNull('floor.deleted_at')
            ->where('room.hams_room_class_id', $class)
            ->orderBy('floor.hams_sort_order')->orderBy('floor.name')->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->get(['room.id', 'room.parent_id', 'room.hams_room_number', 'floor.name as floor']);
    }

    /**
     * Gives each planned asset its tag: tags of the same department and type are numbered on from the last one used.
     *
     * @param  \Illuminate\Support\Collection<int, array{room: object, model: int, area: string|null}>  $plan
     * @param  \Illuminate\Support\Collection<int, string>  $prefixes  tag start per model
     */
    private function tagPlan(int $property, \Illuminate\Support\Collection $plan, \Illuminate\Support\Collection $prefixes, bool $lock): \Illuminate\Support\Collection
    {
        $counts = $plan->countBy(fn ($row) => $prefixes[$row['model']]);
        $tags = $counts->map(fn ($count, $prefix) => $this->nextTags($property, $prefix, $count, $lock))->all();

        return $plan->map(function ($row) use ($prefixes, &$tags) {
            $prefix = $prefixes[$row['model']];

            return $row + ['tag' => array_shift($tags[$prefix])];
        });
    }

    /** Saves one new asset of the property in "In use" and records it in the asset's history. */
    private function createAsset(int $property, array $columns): Asset
    {
        $asset = new Asset;
        $asset->forceFill($columns + ['company_id' => $property, 'created_by' => auth()->id()]);
        if (! $asset->save()) {
            throw ValidationException::withMessages($asset->getErrors()->toArray());
        }
        HamsAssetRecordController::record($property, $asset->id, 'registered', null, $asset->asset_tag, null);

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
        'purchase_date.required' => 'hams/assets.purchase_date_required',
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
    private const PHOTO_KB = 5120;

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
            // The dashboard's "Open defects": the latest inspection found the asset defective or missing.
            'condition' => $request->input('condition') === 'open_defects' ? 'open_defects' : null,
            // ?q[]=x arrives as an array; anything but a string means no search.
            'q' => is_string($request->input('q')) ? trim(preg_replace('/\s+/', ' ', mb_substr($request->input('q'), 0, 100))) : '',
        ];
        $this->logOtherPropertyLocation($property, $filters['floor']);
        $this->logOtherPropertyLocation($property, $filters['room']);

        // "room 301" is a search for 301: the word only says what the number is.
        $search = preg_replace('/\broom (?=\S*\d)/iu', '', $filters['q']);
        $words = array_values(array_unique(array_filter(explode(' ', $search), fn (string $word) => $word !== '')));
        // The whole search too, for a room number with a space in it.
        $roomKeys = array_map([HamsLocationController::class, 'roomKey'], [$search, ...$words]);

        $assets = DB::table('assets')
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')
            // Rooms and floors of other properties never join, so their ids simply match nothing.
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')
                ->where('room.hams_type', 'room')->where('room.company_id', $property))
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->leftJoin('departments', 'departments.id', '=', 'assets.hams_department_id')
            ->leftJoinSub(HamsInspectionController::latestConditions($property), 'latest', 'latest.asset_id', '=', 'assets.id')
            ->when($roomsOnly, fn ($query) => $query->whereNotNull('room.id'))
            ->when($filters['floor'], fn ($query, $id) => $query->where('floor.id', $id))
            ->when($filters['room'], fn ($query, $id) => $query->where('room.id', $id))
            ->when($filters['type'], fn ($query, $id) => $query->where('categories.id', $id))
            ->when($filters['condition'], fn ($query) => $query->whereIn('latest.condition', ['defective', 'missing']))
            // Retired assets are hidden unless a status is chosen; the defects list keeps them, as the dashboard counts them.
            ->when($filters['status'], fn ($query, $id) => $query->where('assets.status_id', $id),
                fn ($query) => $query->when(! $filters['condition'], fn ($query) => $query->where(fn ($q) => $q->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0))))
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
            })->orderByRaw('CASE WHEN room.hams_room_key IN ('.implode(',', array_fill(0, count($roomKeys), '?')).') THEN 0 ELSE 1 END', $roomKeys))
            // Unplaced assets last; then floor order, room in natural order (shorter numbers first), tag.
            ->orderByRaw('floor.id IS NULL')->orderBy('floor.hams_sort_order')->orderBy('floor.name')
            ->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')->orderBy('assets.id')
            ->select([
                'assets.id', 'assets.asset_tag', 'assets.serial', 'assets.hams_old_label', 'assets.name',
                'models.name as model', 'categories.name as type', 'status_labels.name as status', 'departments.name as department',
                'status_labels.archived as retired', 'status_labels.deployable', 'status_labels.pending', 'room.hams_room_number as room', 'room.name as room_name',
                'floor.name as floor', 'latest.condition', 'latest.condition_at', 'latest.condition_note',
            ])
            ->paginate(self::PER_PAGE)->withQueryString();

        $locations = DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')->whereNull('deleted_at');

        return view('hams.assets.index', [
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
            'statuses' => DB::table('status_labels')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'archived']),
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
        ]);
    }
}
