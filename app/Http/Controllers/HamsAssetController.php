<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResolvesHamsProperty;
use App\Models\Asset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Asset registry of the signed-in user's property: Property Admins search and register assets,
 * every HAMS role can view the assets placed in rooms.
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

    public function create(): View
    {
        $property = $this->propertyId(['property']);
        $rooms = DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')->whereNull('deleted_at');

        return view('hams.assets.create', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'nextTag' => $this->nextTag($property),
            'models' => self::models()->orderBy('categories.name')->orderBy('models.name')
                ->get(['models.id', 'models.name', 'categories.name as type']),
            'floors' => (clone $rooms)->where('hams_type', 'floor')->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']),
            'rooms' => $rooms->where('hams_type', 'room')->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key')
                ->get(['id', 'parent_id', 'hams_room_number', 'name', 'hams_out_of_service']),
            'statuses' => self::statuses()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Registers an asset in the signed-in Property Admin's property; the system assigns the tag.
     */
    public function store(Request $request): RedirectResponse
    {
        $property = $this->propertyId(['property']);
        $request->merge(array_map(fn ($value) => is_string($value) ? trim($value) : $value,
            $request->only('name', 'serial', 'old_label')));
        $this->logOtherPropertyLocation($property, $request->input('room_id'));
        $data = $request->validate([
            'model_id' => self::modelRule(),
            'status_id' => self::statusRule(),
            'room_id' => self::roomRule($property),
            'name' => ['nullable', 'string', 'max:255'],
            'serial' => ['nullable', 'string', 'max:191'],
            'old_label' => ['nullable', 'string', 'max:100'],
        ], array_map('trans', self::MESSAGES));
        self::ensureUniqueSerial($property, $data['serial'] ?? null);

        $asset = DB::transaction(function () use ($property, $data) {
            $asset = new Asset;
            $asset->forceFill([
                'asset_tag' => $this->nextTag($property, true), 'model_id' => $data['model_id'], 'status_id' => $data['status_id'],
                'company_id' => $property, 'location_id' => $data['room_id'], 'rtd_location_id' => $data['room_id'],
                'name' => ($data['name'] ?? null) ?: null, 'serial' => ($data['serial'] ?? null) ?: null,
                'hams_old_label' => ($data['old_label'] ?? null) ?: null,
                'created_by' => auth()->id(),
            ]);
            if (! $asset->save()) {
                throw ValidationException::withMessages($asset->getErrors()->toArray());
            }
            HamsAssetRecordController::record($property, $asset->id, 'registered', null, $asset->asset_tag, null);

            return $asset;
        });

        return to_route('hams.assets.index', ['q' => $asset->asset_tag])
            ->with('success', trans('hams/assets.registered', ['tag' => $asset->asset_tag]));
    }

    /**
     * Next tag of the property: its code and a five-digit sequence, e.g. MNL-BAY-00042.
     * With $lock, the property row is locked so two registrations never get the same number.
     */
    private function nextTag(int $property, bool $lock = false): string
    {
        $query = DB::table('companies')->where('id', $property);
        $code = ($lock ? $query->lockForUpdate() : $query)->value('property_code');
        $prefix = $code.'-';
        // Soft-deleted assets count too, so a tag is never handed out twice. Parsed in PHP to work on every driver.
        $last = DB::table('assets')->where('asset_tag', 'like', addcslashes($prefix, '%_\\').'%')->pluck('asset_tag')
            ->map(fn ($tag) => substr($tag, strlen($prefix)))
            ->filter(fn ($number) => ctype_digit($number))
            ->map(fn ($number) => (int) $number)
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
    }

    /** Validation messages shared by registration and editing; none of them names another property. */
    public const MESSAGES = [
        'model_id.*' => 'hams/assets.model_invalid',
        'status_id.*' => 'hams/assets.status_invalid',
        'room_id.*' => 'hams/assets.room_invalid',
    ];

    public static function models()
    {
        return DB::table('models')->join('categories', 'categories.id', '=', 'models.category_id')
            ->whereNull('models.deleted_at')->whereNull('categories.deleted_at')->where('categories.category_type', 'asset');
    }

    /** Statuses an asset can be given directly; archived ones (Retired) only come from the Retire action. */
    public static function statuses()
    {
        return DB::table('status_labels')->whereNull('deleted_at')->where('archived', 0);
    }

    /** @return array<int, mixed> */
    public static function modelRule(): array
    {
        return ['required', 'integer', Rule::exists('models', 'id')->where(fn ($q) => $q->whereNull('deleted_at')
            ->whereIn('category_id', DB::table('categories')->where('category_type', 'asset')->whereNull('deleted_at')->select('id')))];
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
            // ?q[]=x arrives as an array; anything but a string means no search.
            'q' => is_string($request->input('q')) ? trim(preg_replace('/\s+/', ' ', mb_substr($request->input('q'), 0, 100))) : '',
        ];

        $assets = DB::table('assets')
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')
            // Rooms and floors of other properties never join, so their ids simply match nothing.
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')
                ->where('room.hams_type', 'room')->where('room.company_id', $property))
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->leftJoinSub(HamsInspectionController::latestConditions($property), 'latest', 'latest.asset_id', '=', 'assets.id')
            ->when($roomsOnly, fn ($query) => $query->whereNotNull('room.id'))
            ->when($filters['floor'], fn ($query, $id) => $query->where('floor.id', $id))
            ->when($filters['room'], fn ($query, $id) => $query->where('room.id', $id))
            ->when($filters['type'], fn ($query, $id) => $query->where('categories.id', $id))
            ->when($filters['status'], fn ($query, $id) => $query->where('assets.status_id', $id),
                fn ($query) => $query->where(fn ($q) => $q->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0)))
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $needle = '%'.addcslashes(str_replace(' ', '', $filters['q']), '%_\\').'%';
                $query->where(function ($match) use ($needle) {
                    foreach (['assets.asset_tag', 'assets.serial', 'assets.hams_old_label'] as $column) {
                        $match->orWhereRaw("REPLACE($column, ' ', '') LIKE ?", [$needle]);
                    }
                });
            })
            // Unplaced assets last; then floor order, room in natural order (shorter numbers first), tag.
            ->orderByRaw('floor.id IS NULL')->orderBy('floor.hams_sort_order')->orderBy('floor.name')
            ->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')->orderBy('assets.id')
            ->select([
                'assets.id', 'assets.asset_tag', 'assets.serial', 'assets.hams_old_label', 'assets.name',
                'models.name as model', 'categories.name as type', 'status_labels.name as status',
                'status_labels.archived as retired', 'room.hams_room_number as room', 'room.name as room_name',
                'floor.name as floor', 'latest.condition', 'latest.condition_at',
            ])
            ->paginate(self::PER_PAGE)->withQueryString();

        $locations = DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')->whereNull('deleted_at');

        return view('hams.assets.index', [
            'page' => $roomsOnly ? 'rooms' : 'registry',
            // Property Admins and Staff with "Manage assets" open an asset to edit or move it.
            'canManage' => auth()->user()->hamsRole() === 'property'
                || (auth()->user()->hamsRole() === 'staff' && auth()->user()->hasAccess('assets.edit')),
            'pageRoute' => $roomsOnly ? 'hams.assets.rooms' : 'hams.assets.index',
            'assets' => $assets,
            'filters' => $filters,
            'floors' => (clone $locations)->where('hams_type', 'floor')->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']),
            'rooms' => $locations->where('hams_type', 'room')->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key')
                ->get(['id', 'parent_id', 'hams_room_number', 'name']),
            'types' => DB::table('categories')->where('category_type', 'asset')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'statuses' => DB::table('status_labels')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'archived']),
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
        ]);
    }
}
