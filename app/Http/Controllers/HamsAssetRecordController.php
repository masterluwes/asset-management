<?php

namespace App\Http\Controllers;

use App\Enums\FileStorage;
use App\Helpers\HamsPhotos;
use App\Helpers\HamsRepairs;
use App\Helpers\HamsTime;
use App\Helpers\Helper;
use App\Helpers\SecurityLog;
use App\Http\Traits\ResolvesHamsProperty;
use App\Models\Asset;
use App\Models\Setting;
use Carbon\Carbon;
use Com\Tecnick\Barcode\Barcode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * One asset of the signed-in user's property: its details and history, and the Edit, Move (FR-04),
 * Retire and Reinstate (FR-05) actions. The tag never changes and assets are never deleted.
 */
class HamsAssetRecordController extends Controller
{
    use ResolvesHamsProperty;

    public const RETIRE_REASONS = ['broken', 'disposed', 'lost', 'sold', 'mistake', 'other'];

    public const CONDITION_PER_PAGE = 20;

    /** How many events and room neighbours the Overview shows before its "see all" link. */
    private const OVERVIEW_ROWS = 5;

    /**
     * The Overview tab (TI2-185), like Snipe-IT's Info tab. Everyone of the property may open it, so a QR scan works
     * for them too; only people who manage assets see Edit, Move, Print label and the "Add" links.
     */
    public function show(int $asset): View
    {
        $property = $this->propertyId();
        $record = self::asset($property, $asset);

        $company = DB::table('companies')->where('id', $property)->first(['name', 'property_code']);
        $details = $this->details($record);
        $warrantyEnds = $details->purchase_date && $details->warranty_months
            ? Carbon::parse($details->purchase_date)->addMonths((int) $details->warranty_months) : null;

        return view('hams.assets.show', [
            'property' => $company,
            'tagParts' => HamsAssetController::tagParts($company->property_code.'-', $record->asset_tag),
            'asset' => $details,
            'specs' => HamsAssetController::specFields($record->model_id)->mapWithKeys(fn ($field) => [$field->name => $record->{$field->db_column}]),
            'photo' => self::photoUrl($record),
            'warrantyEnds' => $warrantyEnds,
            'value' => self::currentValue($details),
            'version' => $this->version($record),
            'canEdit' => $this->canManageAssets(),
            'canRetire' => auth()->user()->hamsCan('retire_assets'),
            'returnsTo' => $details->retired ? $this->statusAfterReinstating($record) : null,
            'events' => $this->timeline($record->id)->limit(self::OVERVIEW_ROWS)->get(),
            'neighbours' => $details->room ? $this->neighbours($property, $record) : collect(),
            'shown' => self::OVERVIEW_ROWS,
            // The room picker is only in the Reinstate form; Move has its own page.
            'rooms' => $details->retired ? $this->rooms($property) : collect(),
            'floors' => $details->retired ? $this->floors($property) : collect(),
        ]);
    }

    /**
     * What the asset is worth today: its cost goes down by the same amount every full month of its useful life, to zero.
     * public/hams/asset-form.js shows the same sum while the form is filled in.
     *
     * @return array{amount: float, used: int, months: int}|null
     */
    public static function currentValue(object $asset): ?array
    {
        if (! $asset->purchase_date || $asset->purchase_cost === null || ! $asset->hams_useful_life_years) {
            return null;
        }
        [$bought, $today] = [Carbon::parse($asset->purchase_date), Carbon::parse(HamsTime::today())];
        $months = (int) $asset->hams_useful_life_years * 12;
        $passed = ($today->year - $bought->year) * 12 + $today->month - $bought->month - ($today->day < $bought->day ? 1 : 0);
        $used = max(0, min($months, $passed));

        return ['amount' => round((float) $asset->purchase_cost * (1 - $used / $months), 2), 'used' => $used, 'months' => $months];
    }

    /**
     * The other assets in the same room, without retired ones: problems first, then by name.
     */
    private function neighbours(int $property, Asset $asset): Collection
    {
        return DB::table('assets')->where('assets.company_id', $property)->where('assets.location_id', $asset->location_id)
            ->where('assets.id', '!=', $asset->id)->whereNull('assets.deleted_at')
            ->join('status_labels', 'status_labels.id', '=', 'assets.status_id')->where('status_labels.archived', 0)
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->where('assets.hams_mistake', false)->tap(fn ($query) => HamsRepairs::join($query, $property))
            ->get(['assets.id', 'assets.asset_tag', 'assets.name', 'models.name as model', 'status_labels.name as status', 'status_labels.archived as retired',
                'status_labels.deployable', 'status_labels.pending', ...HamsRepairs::columns()])
            ->sortBy(fn ($other) => [$other->state === 'ok' ? 1 : 0, mb_strtolower($other->name ?: (string) $other->model), $other->asset_tag])
            ->values();
    }

    /**
     * The asset's recorded changes and inspection results in one list, newest first.
     *
     * @param  array<int, string>|null  $actions  only these changes, or all of them
     */
    private function timeline(int $asset, ?array $actions = null): Builder
    {
        $events = DB::table('hams_asset_history')->where('asset_id', $asset)
            ->when($actions, fn ($query) => $query->whereIn('action', $actions))
            ->selectRaw("id, 'event' as kind, action, created_at as happened_at, actor_name as who, role, summary, reason, changes,
                NULL as result, NULL as note, NULL as room_number, NULL as floor_name, NULL as inspection_id");
        // shortcut: defect and repair entries join this union as their own kind when the defect feature is built (TI2-170).
        $results = DB::table('hams_inspection_results as r')->join('hams_inspections as i', 'i.id', '=', 'r.inspection_id')
            ->where('r.asset_id', $asset)
            ->selectRaw("r.id, 'inspection' as kind, NULL as action, i.submitted_at as happened_at, i.inspector_name as who, i.inspector_role as role,
                NULL as summary, NULL as reason, NULL as changes, r.result, r.note, r.room_number, r.floor_name, r.inspection_id");

        return DB::query()->fromSub($events->unionAll($results), 'timeline')
            ->orderByDesc('happened_at')->orderByDesc('kind')->orderByDesc('id');
    }

    /**
     * The History tab: every recorded change and inspection result of the asset, newest first.
     */
    public function history(int $asset): View
    {
        $property = $this->propertyId();
        $record = self::asset($property, $asset);

        return view('hams.assets.history', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'asset' => $this->details($record),
            'history' => $this->timeline($record->id)->paginate(self::CONDITION_PER_PAGE),
        ]);
    }

    /**
     * The asset's QR code. It holds the same address as the printed label (/hardware/{id}), which sends
     * HAMS users on to this asset page.
     */
    public function qr(int $asset): Response
    {
        $record = self::asset($this->propertyId(), $asset);
        $type = Setting::getSettings()->label2_2d_type;
        abort_if(! $type || $type === 'none', 404);
        $size = Helper::barcodeDimensions($type);

        $png = (new Barcode)->getBarcodeObj($type, route('hardware.show', $record->id), $size['height'], $size['width'], 'black', [-2, -2, -2, -2])
            ->getPngData();

        return response($png, 200, ['Content-Type' => 'image/png']);
    }

    /**
     * Print label: the same HAMS label as on the Print labels page, for this one asset.
     */
    public function label(int $asset): RedirectResponse
    {
        $record = self::asset($this->managedProperty(), $asset);

        return to_route('hams.assets.labels.print', ['ids' => [$record->id]]);
    }

    /**
     * The Condition tab (FR-29): the asset's inspection results wherever it was, with its lifecycle events, newest first,
     * and a summary for repair-or-replace decisions. Read-only, and only for the Property Admin of the asset's property.
     */
    public function condition(int $asset): View
    {
        $property = $this->propertyId(['property']);
        $record = $this->asset($property, $asset);

        $timeline = $this->timeline($record->id, ['registered', 'moved', 'retired', 'reinstated'])
            ->paginate(self::CONDITION_PER_PAGE);

        $inspected = DB::table('hams_inspection_results as r')->join('hams_inspections as i', 'i.id', '=', 'r.inspection_id')
            ->where('r.asset_id', $record->id);
        $lastYear = (clone $inspected)->where('i.submitted_at', '>=', now()->subYear())
            ->selectRaw("SUM(CASE WHEN r.result = 'defective' THEN 1 ELSE 0 END) as defective, SUM(CASE WHEN r.result = 'missing' THEN 1 ELSE 0 END) as missing")
            ->first();

        return view('hams.assets.condition', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'asset' => $this->details($record),
            'timeline' => $timeline,
            'summary' => (object) [
                'registered' => $record->created_at,
                'inspections' => (clone $inspected)->count(),
                'defective' => (int) $lastYear->defective,
                'missing' => (int) $lastYear->missing,
                'latest' => (clone $inspected)->orderByDesc('r.id')->first(['r.result', 'i.submitted_at']),
            ],
        ]);
    }

    public function edit(int $asset): View|RedirectResponse
    {
        $property = $this->managedProperty();
        $record = $this->asset($property, $asset);
        if ($this->isRetired($record)) {
            return to_route('hams.assets.show', $record->id)->withErrors(['asset' => trans('hams/assets.retired_locked')]);
        }

        return view('hams.assets.edit', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'asset' => $this->details($record),
            'version' => $this->version($record),
            ...HamsAssetController::modelChoices($property),
            'specValues' => $record->getAttributes(),
            // Repairs have their own buttons, so only statuses in use are offered, and the one it has now. Snipe-IT's own
            // "Ready to Deploy" means nothing in a hotel.
            // An asset in repair keeps its status: Maintenance and Staff end the repair.
            'inRepair' => $inRepair = HamsRepairs::isRepairStatus((int) $record->status_id),
            'statuses' => HamsAssetController::statuses()->when($inRepair, fn ($query) => $query->where('id', $record->status_id))->where(fn ($query) => $query->where(fn ($usable) => $usable->where('deployable', 1)->where('name', '!=', 'Ready to Deploy'))->orWhere('id', $record->status_id))->orderBy('name')->get(['id', 'name']),
            'departments' => HamsDepartmentController::choices($property, $record->hams_department_id)->orderBy('name')->get(['id', 'name', 'hams_code', 'hams_active']),
            'suppliers' => HamsAssetController::supplierNames($property),
        ]);
    }

    /**
     * Saves changed details. The tag and the room are not editable here: the tag never changes and rooms change by Move.
     */
    public function update(Request $request, int $asset): RedirectResponse
    {
        $property = $this->managedProperty();
        $request->merge(array_map(fn ($value) => is_string($value) ? trim($value) : $value,
            $request->only('name', 'serial', 'old_label', 'notes', 'supplier', 'purchase_cost', 'order_number')));
        // Once an asset has a purchase date it cannot be cleared: depreciation needs it.
        $hadDate = (bool) DB::table('assets')->where('id', $asset)->where('company_id', $property)->value('purchase_date');
        [$details, $specNames] = HamsAssetController::detailRules($request, $property, $hadDate);
        $data = $request->validate([
            'status_id' => HamsAssetController::statusRule(),
            'department_id' => HamsDepartmentController::rule($property, $request->input('department_id'),
                DB::table('assets')->where('id', $asset)->where('company_id', $property)->value('hams_department_id')),
            'name' => ['nullable', 'string', 'max:255'],
            'serial' => ['nullable', 'string', 'max:191'],
            'old_label' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$details,
            'version' => ['required', 'string'],
        ], array_map('trans', HamsAssetController::MESSAGES + ['department_id.*' => 'hams/departments.invalid']), $specNames);
        $photo = $request->file('photo');
        HamsAssetController::ensureUniqueSerial($property, $data['serial'] ?? null, $asset);

        $changed = DB::transaction(function () use ($property, $asset, $data, $photo) {
            $record = $this->lockedForChange($property, $asset, $data['version']);
            if ((int) $data['status_id'] !== (int) $record->status_id && HamsRepairs::isRepairStatus((int) $record->status_id)) {
                throw ValidationException::withMessages(['status_id' => trans('hams/repairs.status_locked')]);
            }
            $before = $this->editable($record);
            $record->forceFill([
                'model_id' => $data['model_id'], 'status_id' => $data['status_id'], 'name' => ($data['name'] ?? null) ?: null,
                'hams_department_id' => $data['department_id'] ?? null,
                'serial' => ($data['serial'] ?? null) ?: null, 'hams_old_label' => ($data['old_label'] ?? null) ?: null,
                'notes' => ($data['notes'] ?? null) ?: null,
            ] + HamsAssetController::detailColumns($property, $data, $record->supplier_id ? (int) $record->supplier_id : null));
            if (array_key_exists('area', $data)) {
                $record->forceFill(['hams_area' => $data['area'] ?: null]);
            }
            $oldPhoto = $record->image;
            if ($photo) {
                $record->image = HamsAssetController::savePhoto(HamsPhotos::clean($photo), $photo->extension());
            }
            $after = $this->editable($record);
            $changes = [];
            // A new model may bring other spec fields, so both sides' fields are compared.
            foreach (array_keys($before + $after) as $field) {
                if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                    $changes[$field] = ['old' => $before[$field] ?? null, 'new' => $after[$field] ?? null];
                }
            }
            if ($changes) {
                $this->save($record);
                if ($photo && $oldPhoto) {
                    Storage::disk('public')->delete(FileStorage::Assets->publicPath().$oldPhoto);
                }
                self::record($property, $record->id, 'updated', $changes, null, null);
            }

            return (bool) $changes;
        });

        return to_route('hams.assets.show', $asset)
            ->with('success', trans($changed ? 'hams/assets.saved' : 'hams/assets.no_changes'));
    }

    public function moveForm(int $asset): View|RedirectResponse
    {
        $property = $this->managedProperty();
        $record = $this->asset($property, $asset);
        if ($this->isRetired($record)) {
            return to_route('hams.assets.show', $record->id)->withErrors(['asset' => trans('hams/assets.retired_locked')]);
        }

        return view('hams.assets.move', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'asset' => $this->details($record),
            'version' => $this->version($record),
            'rooms' => $this->rooms($property),
            'floors' => $this->floors($property),
        ]);
    }

    public function move(Request $request, int $asset): RedirectResponse
    {
        $property = $this->managedProperty();
        $this->logOtherPropertyLocation($property, $request->input('room_id'));
        $data = $request->validate([
            'room_id' => HamsAssetController::roomRule($property),
            'reason' => ['nullable', 'string', 'max:500'],
            'version' => ['required', 'string'],
        ], array_map('trans', HamsAssetController::MESSAGES));

        DB::transaction(function () use ($property, $asset, $data) {
            $record = $this->lockedForChange($property, $asset, $data['version']);
            if ((int) $record->location_id === (int) $data['room_id']) {
                throw ValidationException::withMessages(['room_id' => trans('hams/assets.same_room')]);
            }
            $this->moveTo($property, $record, (int) $data['room_id'], ($data['reason'] ?? null) ?: null);
        });

        return to_route('hams.assets.show', $asset)->with('success', trans('hams/assets.moved'));
    }

    public function retireForm(int $asset): View|RedirectResponse
    {
        $property = $this->propertyFor('retire_assets');
        $record = $this->asset($property, $asset);
        if ($this->isRetired($record)) {
            return to_route('hams.assets.show', $record->id)->withErrors(['asset' => trans('hams/assets.already_retired')]);
        }

        return view('hams.assets.retire', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'asset' => $this->details($record),
            'version' => $this->version($record),
        ]);
    }

    public function retire(Request $request, int $asset): RedirectResponse
    {
        $property = $this->propertyFor('retire_assets');
        $data = $request->validate([
            'reason' => ['required', Rule::in(self::RETIRE_REASONS)],
            'note' => ['nullable', 'required_if:reason,other', 'string', 'max:500'],
            'retired_on' => ['required', 'date', 'before_or_equal:'.HamsTime::today()],
            'confirm' => ['accepted'],
            'version' => ['required', 'string'],
        ]);
        DB::transaction(function () use ($property, $asset, $data) {
            $record = $this->lockedForChange($property, $asset, $data['version']);
            if ($this->isRetired($record)) {
                throw ValidationException::withMessages(['asset' => trans('hams/assets.already_retired')]);
            }
            $this->retireAs($property, $record, $data['reason'], $data['note'] ?? null, $data['retired_on']);
        });

        return to_route('hams.assets.show', $asset)->with('success', trans('hams/assets.retired'));
    }

    /** Retires a locked asset; "mistake" also leaves it out of every count. */
    public function retireAs(int $property, Asset $record, string $reason, ?string $note, string $date): void
    {
        $retired = DB::table('status_labels')->whereNull('deleted_at')->where('archived', 1)
            ->orderByRaw("CASE WHEN name = 'Retired' THEN 0 ELSE 1 END")->orderBy('id')->first(['id', 'name']);
        if (! $retired) {
            throw ValidationException::withMessages(['reason' => trans('hams/assets.no_retired_status')]);
        }
        $previousStatus = (int) $record->status_id;
        $record->forceFill(['status_id' => $retired->id, 'hams_mistake' => $reason === 'mistake']);
        $this->save($record);
        HamsRepairs::close($property, $record->id);
        self::record($property, $record->id, 'retired', [
            'Status' => ['old' => DB::table('status_labels')->where('id', $previousStatus)->value('name'), 'new' => $retired->name],
            'Retired on' => ['old' => null, 'new' => $date],
            'meta' => ['status_id' => $previousStatus],
        ], null, trans('hams/assets.retire_reasons.'.$reason).($note ? ': '.$note : ''));
    }

    /** Moves a locked asset to a room of its property and records it. */
    public function moveTo(int $property, Asset $record, int $room, ?string $reason): void
    {
        $from = $this->place($record->location_id);
        $record->forceFill(['location_id' => $room, 'rtd_location_id' => $room]);
        $this->save($record);
        self::record($property, $record->id, 'moved', ['Room' => ['old' => $from, 'new' => $this->place($room)]],
            trans('hams/assets.moved_summary', ['from' => $from, 'to' => $this->place($room)]), $reason);
    }

    public function reinstate(Request $request, int $asset): RedirectResponse
    {
        $property = $this->propertyFor('retire_assets');
        $this->logOtherPropertyLocation($property, $request->input('room_id'));
        $data = $request->validate([
            'room_id' => HamsAssetController::roomRule($property),
            'reason' => ['required', 'string', 'max:500'],
            'version' => ['required', 'string'],
        ], array_map('trans', HamsAssetController::MESSAGES));

        $status = DB::transaction(function () use ($property, $asset, $data) {
            $record = $this->lockedForChange($property, $asset, $data['version']);
            if (! $this->isRetired($record)) {
                throw ValidationException::withMessages(['asset' => trans('hams/assets.not_retired')]);
            }
            $status = $this->statusAfterReinstating($record);
            if (! $status) {
                throw ValidationException::withMessages(['reason' => trans('hams/assets.status_invalid')]);
            }
            $from = $this->place($record->location_id);
            $before = DB::table('status_labels')->where('id', $record->status_id)->value('name');
            $record->forceFill(['status_id' => $status->id, 'hams_mistake' => false, 'location_id' => $data['room_id'], 'rtd_location_id' => $data['room_id']]);
            $this->save($record);
            self::record($property, $record->id, 'reinstated', [
                'Status' => ['old' => $before, 'new' => $status->name],
                'Room' => ['old' => $from, 'new' => $this->place($data['room_id'])],
            ], null, $data['reason']);

            return $status->name;
        });

        return to_route('hams.assets.show', $asset)->with('success', trans('hams/assets.reinstated', ['status' => $status]));
    }

    /**
     * The status a retired asset returns to: the one it had before retirement, or the first usable status if that one is gone.
     */
    private function statusAfterReinstating(Asset $asset): ?object
    {
        $previous = json_decode((string) DB::table('hams_asset_history')->where('asset_id', $asset->id)
            ->where('action', 'retired')->orderByDesc('id')->value('changes'), true)['meta']['status_id'] ?? null;

        return HamsAssetController::statuses()->where('id', $previous)->first(['id', 'name'])
            ?? HamsAssetController::statuses()->orderByDesc('deployable')->orderBy('id')->first(['id', 'name']);
    }

    /**
     * Appends one entry to the asset's permanent history.
     *
     * @param  array<string, array{old: mixed, new: mixed}|array<string, int>>|null  $changes
     */
    public static function record(int $property, int $asset, string $action, ?array $changes, ?string $summary, ?string $reason): void
    {
        DB::table('hams_asset_history')->insert([
            'company_id' => $property, 'asset_id' => $asset,
            'actor_id' => auth()->id(), 'actor_name' => auth()->user()->display_name,
            'role' => trans('general.hams_roles.'.auth()->user()->hamsRole()), 'action' => $action,
            'changes' => $changes === null ? null : json_encode($changes, JSON_THROW_ON_ERROR),
            'summary' => $summary, 'reason' => $reason, 'created_at' => now(),
        ]);
    }

    /**
     * The asset, only if it belongs to the property; another property's asset is logged and answered as not found.
     */
    public static function asset(int $property, int $id, bool $lock = false): Asset
    {
        $query = Asset::query()->where('company_id', $property)->whereKey($id);
        $asset = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $asset) {
            if (DB::table('assets')->where('id', $id)->where('company_id', '!=', $property)->exists()) {
                SecurityLog::blockedCrossPropertyRequest(request(), Asset::class, [$id]);
            }
            abort(404);
        }

        return $asset;
    }

    /**
     * Locks the asset and refuses the change when someone saved it after the form was opened, or when it is retired.
     */
    private function lockedForChange(int $property, int $id, string $version): Asset
    {
        $asset = $this->asset($property, $id, true);
        if ($this->version($asset) !== $version) {
            $last = DB::table('hams_asset_history')->where('asset_id', $asset->id)->orderByDesc('id')->first(['actor_name', 'created_at']);
            throw ValidationException::withMessages(['version' => trans('hams/assets.stale', [
                'name' => $last->actor_name ?? trans('hams/assets.someone'),
                'time' => HamsTime::dateTime($last->created_at ?? $asset->updated_at),
            ])]);
        }
        // Retire and reinstate check the retired state themselves, with their own message.
        if (! request()->routeIs('hams.assets.retire', 'hams.assets.reinstate') && $this->isRetired($asset)) {
            throw ValidationException::withMessages(['asset' => trans('hams/assets.retired_locked')]);
        }

        return $asset;
    }

    private function save(Asset $asset): void
    {
        if (! $asset->save()) {
            throw ValidationException::withMessages($asset->getErrors()->toArray());
        }
    }

    /**
     * What the form was opened on: the last save time plus the last HAMS history entry,
     * so two changes within the same second still differ.
     */
    private function version(Asset $asset): string
    {
        return $asset->updated_at?->format('Y-m-d H:i:s').'#'.DB::table('hams_asset_history')->where('asset_id', $asset->id)->max('id');
    }

    /**
     * The asset's own photo, else its model's or type's, like Snipe-IT; only a file that is really there,
     * so a missing picture shows "No photo yet" instead of a broken image.
     */
    private static function photoUrl(Asset $asset): ?string
    {
        foreach ([[FileStorage::Assets, $asset->image], [FileStorage::Models, $asset->model?->image],
            [FileStorage::Categories, $asset->model?->category?->image]] as [$storage, $file]) {
            if ($file && Storage::disk('public')->exists($storage->publicPath().$file)) {
                return Storage::disk('public')->url($storage->publicPath().$file);
            }
        }

        return null;
    }

    public function isRetired(Asset $asset): bool
    {
        return (bool) DB::table('status_labels')->where('id', $asset->status_id)->value('archived');
    }

    /**
     * Readable values of the editable fields, so the history stores names rather than ids.
     *
     * @return array<string, string|null>
     */
    private function editable(Asset $asset): array
    {
        return [
            'Model' => DB::table('models')->where('id', $asset->model_id)->value('name'),
            'Status' => DB::table('status_labels')->where('id', $asset->status_id)->value('name'),
            'Department' => $asset->hams_department_id ? DB::table('departments')->where('id', $asset->hams_department_id)->value('name') : null,
            'Area' => self::areaName($asset->hams_area ?? DB::table('models')->join('categories', 'categories.id', '=', 'models.category_id')
                ->where('models.id', $asset->model_id)->value('categories.hams_area')),
            'Name' => $asset->name ?: null,
            'Serial' => $asset->serial ?: null,
            'Old label' => $asset->hams_old_label ?: null,
            'Notes' => $asset->notes ?: null,
            'Purchase date' => $asset->purchase_date ? substr((string) $asset->purchase_date, 0, 10) : null,
            'Cost' => $asset->purchase_cost !== null ? number_format((float) $asset->purchase_cost, 2, '.', '') : null,
            'Useful life (years)' => $asset->hams_useful_life_years !== null ? (string) $asset->hams_useful_life_years : null,
            'Supplier' => $asset->supplier_id ? DB::table('suppliers')->where('id', $asset->supplier_id)->value('name') : null,
            'Warranty (months)' => $asset->warranty_months !== null ? (string) $asset->warranty_months : null,
            'Order number' => $asset->order_number ?: null,
            'Date installed' => $asset->hams_installed_on ? substr((string) $asset->hams_installed_on, 0, 10) : null,
            'Photo' => $asset->image ?: null,
        ] + HamsAssetController::specFields($asset->model_id)
            ->mapWithKeys(fn ($field) => [$field->name => ($asset->{$field->db_column} ?? '') === '' ? null : (string) $asset->{$field->db_column}])->all();
    }

    /** "Bathroom" for bathroom; null for an asset without an area. */
    public static function areaName(?string $area): ?string
    {
        return $area ? trans('hams/room-classes.areas.'.$area) : null;
    }

    /** "Floor · Room", the way the asset lists show a location. */
    private function place(mixed $room): string
    {
        $row = DB::table('locations as room')->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->where('room.id', $room)->first(['room.hams_room_number', 'floor.name as floor']);

        return $row ? $row->floor.' · '.$row->hams_room_number : trans('hams/assets.not_placed');
    }

    /** Also used by the Files tab, whose heading shows the asset name, room and status too (TI2-33). */
    public static function details(Asset $asset): object
    {
        return DB::table('assets')->where('assets.id', $asset->id)
            ->leftJoin('locations as room', 'room.id', '=', 'assets.location_id')
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->leftJoin('departments', 'departments.id', '=', 'assets.hams_department_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'assets.supplier_id')
            ->leftJoin('manufacturers', 'manufacturers.id', '=', 'models.manufacturer_id')
            ->tap(fn ($query) => HamsRepairs::join($query, (int) $asset->company_id))
            ->first([
                'assets.id', 'assets.asset_tag', 'assets.name', 'assets.serial', 'assets.hams_old_label', 'assets.notes',
                'assets.model_id', 'assets.status_id', 'assets.location_id', 'models.name as model', 'categories.name as type',
                'status_labels.name as status', 'status_labels.archived as retired', 'status_labels.deployable', 'status_labels.pending', 'room.hams_room_number as room',
                'room.name as room_name', 'floor.name as floor', 'assets.hams_department_id', 'departments.name as department',
                'assets.purchase_date', 'assets.purchase_cost', 'assets.hams_useful_life_years', 'assets.warranty_months', 'suppliers.name as supplier',
                'assets.order_number', 'assets.hams_installed_on', 'assets.image', 'models.category_id',
                'assets.hams_area', 'categories.hams_area as usual_area',
                'manufacturers.name as manufacturer', 'manufacturers.support_url', 'assets.created_at', 'assets.updated_at',
                ...HamsRepairs::columns(),
            ]);
    }

    private function floors(int $property)
    {
        return DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->whereNull('deleted_at')
            ->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']);
    }

    private function rooms(int $property)
    {
        return DB::table('locations')->where('company_id', $property)->where('hams_type', 'room')->whereNull('deleted_at')
            ->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key')
            ->get(['id', 'parent_id', 'hams_room_number', 'name', 'hams_out_of_service']);
    }
}
