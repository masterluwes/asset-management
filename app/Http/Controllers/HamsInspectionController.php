<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Room inspections of the signed-in user's property (TI2-30): pick a floor and a room,
 * then open the room's checklist. Staff and Property Admin only.
 */
class HamsInspectionController extends Controller
{
    use ResolvesHamsProperty;

    private const INSPECTORS = ['property', 'staff'];

    private const RECENTLY_OPENED_MINUTES = 30;

    public function index(Request $request): View
    {
        $property = $this->propertyId(self::INSPECTORS);
        $company = DB::table('companies')->where('id', $property)->first(['name', 'property_code', 'hams_inspection_interval_days']);
        $floors = DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->whereNull('deleted_at')
            ->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']);
        $floor = $floors->firstWhere('id', $request->integer('floor'));

        return view('hams.inspections.index', [
            'property' => $company,
            'floors' => $floors,
            'floor' => $floor,
            'rooms' => $floor ? $this->rooms($property, $floor->id, $company->hams_inspection_interval_days) : collect(),
        ]);
    }

    public function updateInterval(Request $request): RedirectResponse
    {
        $property = $this->propertyId(['property']);
        $validated = $request->validate(['interval' => ['required', 'integer', 'min:1', 'max:365']]);
        DB::table('companies')->where('id', $property)->update(['hams_inspection_interval_days' => $validated['interval']]);

        return back()->with('success', trans('hams/inspections.interval_saved'));
    }

    public function open(int $room): RedirectResponse
    {
        $property = $this->propertyId(self::INSPECTORS);

        return redirect()->route('hams.inspections.checklist', $this->newChecklist($property, $this->inspectableRoom($property, $room)->id));
    }

    public function checklist(int $checklist): View|RedirectResponse
    {
        $property = $this->propertyId(self::INSPECTORS);
        $checklist = $this->ownChecklist($property, $checklist);
        $room = $this->room($checklist->room_id);
        if (DB::table('hams_inspections')->where('checklist_id', $checklist->id)->exists()) {
            // Submitted inspections are read-only.
            return redirect()->route('hams.inspections.index', ['floor' => $room->floor_id]);
        }

        $order = json_decode($checklist->asset_ids, true);
        $assets = $this->assetQuery($property)->whereIn('assets.id', $order)->get()
            ->sortBy(fn ($asset) => array_search($asset->id, $order))->values();

        return view('hams.inspections.checklist', [
            'checklist' => $checklist,
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'room' => $room,
            'assets' => $assets->groupBy('type'),
            'conditions' => self::latestConditions($property)->whereIn('r.asset_id', $order)->get()->keyBy('asset_id'),
            // Others who opened this room shortly before, so two people don't inspect it at once.
            'recentlyOpened' => DB::table('hams_room_checklists')->where('room_id', $checklist->room_id)
                ->where('opened_by', '!=', $checklist->opened_by)
                ->whereBetween('opened_at', [now()->parse($checklist->opened_at)->subMinutes(self::RECENTLY_OPENED_MINUTES), $checklist->opened_at])
                ->orderByDesc('opened_at')->get(['opened_by_name', 'opened_at']),
        ]);
    }

    /**
     * Saves every asset's result in one step, with the inspector and time taken from the server (TI2-31).
     */
    public function submit(Request $request, int $checklist): RedirectResponse
    {
        $property = $this->propertyId(self::INSPECTORS);
        $checklist = $this->ownChecklist($property, $checklist);
        $room = $this->room($checklist->room_id);
        // A closure, because with() flashes to the session as soon as it is called.
        $submitted = fn () => redirect()->route('hams.inspections.index', ['floor' => $room->floor_id])
            ->with('success', trans('hams/inspections.submitted', ['room' => $room->hams_room_number]))
            ->with('clearDraft', 'hams-inspection-'.$checklist->room_id);

        if (DB::table('hams_inspections')->where('checklist_id', $checklist->id)->exists()) {
            return $submitted();
        }

        $loaded = json_decode($checklist->asset_ids, true);
        if ($loaded === []) {
            return back()->withErrors(['results' => trans('hams/inspections.no_assets_hint')]);
        }

        $current = $this->roomAssets($property, $checklist->room_id)->pluck('id')->all();
        $added = array_values(array_diff($current, $loaded));
        $removed = array_values(array_diff($loaded, $current));
        if ($added || $removed) {
            $tags = fn (array $ids) => DB::table('assets')->whereIn('id', $ids)->orderBy('asset_tag')->pluck('asset_tag')->all();

            return redirect()->route('hams.inspections.checklist', $this->newChecklist($property, $checklist->room_id))
                ->withInput()->with('roomChanged', ['added' => $tags($added), 'removed' => $tags($removed)]);
        }

        $validated = $request->validate(collect($loaded)->flatMap(fn ($id) => [
            "results.$id" => ['required', 'in:working,defective,missing'],
            "notes.$id" => ['nullable', 'string', 'max:1000'],
        ])->all(), [
            'results.*.required' => trans('hams/inspections.result_required'),
            'results.*.in' => trans('hams/inspections.result_required'),
        ]);

        $user = auth()->user();
        $assets = $this->assetQuery($property)->whereIn('assets.id', $loaded)->get()->keyBy('id');
        try {
            DB::transaction(function () use ($checklist, $property, $user, $loaded, $validated, $assets, $room) {
                $now = now();
                $inspection = DB::table('hams_inspections')->insertGetId([
                    'company_id' => $property,
                    'room_id' => $checklist->room_id,
                    'checklist_id' => $checklist->id,
                    'inspector_id' => $user->id,
                    'inspector_name' => $user->display_name ?: $user->getFullNameAttribute(),
                    'inspector_role' => $user->hamsRole(),
                    'submitted_at' => $now,
                ]);
                DB::table('hams_inspection_results')->insert(array_map(fn ($id) => [
                    'inspection_id' => $inspection,
                    'company_id' => $property,
                    'asset_id' => $id,
                    'result' => $validated['results'][$id],
                    'note' => $validated['notes'][$id] ?? null,
                    'asset_tag' => $assets[$id]->asset_tag,
                    'model_name' => $assets[$id]->model,
                    'room_number' => $room->hams_room_number,
                    'floor_name' => $room->floor,
                    'created_at' => $now,
                ], $loaded));
            });
        } catch (UniqueConstraintViolationException) {
            // A second submit of the same checklist raced this one; the first copy is kept.
        }

        return $submitted();
    }

    /**
     * Each asset's latest inspection result and when it was submitted, for the property's assets.
     */
    public static function latestConditions(int $property): QueryBuilder
    {
        return DB::table('hams_inspection_results as r')->join('hams_inspections as i', 'i.id', '=', 'r.inspection_id')
            ->whereIn('r.id', DB::table('hams_inspection_results')->selectRaw('MAX(id)')->where('company_id', $property)->groupBy('asset_id'))
            ->select(['r.asset_id', 'r.result as condition', 'i.submitted_at as condition_at']);
    }

    private function newChecklist(int $property, int $room): int
    {
        $user = auth()->user();

        return DB::table('hams_room_checklists')->insertGetId([
            'company_id' => $property,
            'room_id' => $room,
            'opened_by' => $user->id,
            'opened_by_name' => $user->display_name ?: $user->getFullNameAttribute(),
            'asset_ids' => json_encode($this->roomAssets($property, $room)->pluck('id')),
            'opened_at' => now(),
        ]);
    }

    /**
     * A checklist of the user's property that the user opened; anything else is "not found".
     */
    private function ownChecklist(int $property, int $checklist): object
    {
        $checklist = DB::table('hams_room_checklists')->where('id', $checklist)->where('company_id', $property)
            ->where('opened_by', auth()->id())->first();
        abort_unless($checklist, 404);

        return $checklist;
    }

    private function room(int $room): object
    {
        return DB::table('locations as room')->join('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->where('room.id', $room)->first(['room.hams_room_number', 'room.name', 'floor.id as floor_id', 'floor.name as floor']);
    }

    /**
     * Rooms of a floor that can be inspected, with when each was last inspected and whether it is due.
     */
    private function rooms(int $property, int $floor, int $intervalDays): Collection
    {
        return DB::table('locations')->where('company_id', $property)->where('parent_id', $floor)->where('hams_type', 'room')
            ->whereNull('deleted_at')->where('hams_out_of_service', false)
            ->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key')
            ->get(['id', 'hams_room_number', 'name'])
            ->each(function ($room) use ($intervalDays) {
                $last = DB::table('hams_inspections')->where('room_id', $room->id)->max('submitted_at');
                $room->last_inspected_at = $last ? now()->parse($last) : null;
                $room->due = ! $last || $room->last_inspected_at->lte(now()->subDays($intervalDays));
            });
    }

    private function inspectableRoom(int $property, int $room): object
    {
        $room = DB::table('locations')->where('id', $room)->where('company_id', $property)->where('hams_type', 'room')
            ->whereNull('deleted_at')->where('hams_out_of_service', false)->first(['id']);
        abort_unless($room, 404);

        return $room;
    }

    /**
     * Active assets of a room in a fixed order: by type, then tag (shorter tags first), then id.
     */
    private function roomAssets(int $property, int $room): Collection
    {
        return $this->assetQuery($property)->where('assets.location_id', $room)
            ->orderBy('categories.name')->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')->orderBy('assets.id')
            ->get();
    }

    private function assetQuery(int $property): QueryBuilder
    {
        return DB::table('assets')->where('assets.company_id', $property)->whereNull('assets.deleted_at')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            // Retired assets are not inspected.
            ->where(fn ($query) => $query->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0))
            ->select(['assets.id', 'assets.asset_tag', 'assets.hams_old_label', 'models.name as model', 'categories.name as type']);
    }
}
