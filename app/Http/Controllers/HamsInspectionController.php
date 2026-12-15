<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResolvesHamsProperty;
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
        $room = $this->inspectableRoom($property, $room);
        $user = auth()->user();

        $checklist = DB::table('hams_room_checklists')->insertGetId([
            'company_id' => $property,
            'room_id' => $room->id,
            'opened_by' => $user->id,
            'opened_by_name' => $user->display_name ?: $user->getFullNameAttribute(),
            'asset_ids' => json_encode($this->roomAssets($property, $room->id)->pluck('id')),
            'opened_at' => now(),
        ]);

        return redirect()->route('hams.inspections.checklist', $checklist);
    }

    public function checklist(int $checklist): View
    {
        $property = $this->propertyId(self::INSPECTORS);
        $checklist = DB::table('hams_room_checklists')->where('id', $checklist)->where('company_id', $property)
            ->where('opened_by', auth()->id())->first();
        abort_unless($checklist, 404);

        $order = json_decode($checklist->asset_ids, true);
        $assets = $this->assetQuery($property)->whereIn('assets.id', $order)->get()
            ->sortBy(fn ($asset) => array_search($asset->id, $order))->values();

        return view('hams.inspections.checklist', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'room' => DB::table('locations as room')->join('locations as floor', 'floor.id', '=', 'room.parent_id')
                ->where('room.id', $checklist->room_id)->first(['room.hams_room_number', 'room.name', 'floor.id as floor_id', 'floor.name as floor']),
            'assets' => $assets->groupBy('type'),
            // Others who opened this room shortly before, so two people don't inspect it at once.
            'recentlyOpened' => DB::table('hams_room_checklists')->where('room_id', $checklist->room_id)
                ->where('opened_by', '!=', $checklist->opened_by)
                ->whereBetween('opened_at', [now()->parse($checklist->opened_at)->subMinutes(self::RECENTLY_OPENED_MINUTES), $checklist->opened_at])
                ->orderByDesc('opened_at')->get(['opened_by_name', 'opened_at']),
        ]);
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

    private function assetQuery(int $property): \Illuminate\Database\Query\Builder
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
