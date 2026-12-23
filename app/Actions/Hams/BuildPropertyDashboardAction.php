<?php

namespace App\Actions\Hams;

use App\Helpers\HamsTime;
use App\Http\Controllers\HamsInspectionController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Property Admin dashboard's figures, all from the property's own records.
 * Figures with no records yet are zero, and fill in as soon as records exist.
 */
class BuildPropertyDashboardAction
{
    private const LIST_SIZE = 5;

    /**
     * @return array{property: object, assetCount: int, assetsThisMonth: int, roomCount: int, dueCount: int, overdueCount: int, dueRooms: Collection, defectCount: int, oldestDefectAt: ?string, inRepairCount: int, inRepairStatusId: ?int, statuses: Collection, activity: Collection}
     */
    public static function run(int $property): array
    {
        $company = DB::table('companies')->where('id', $property)->first(['name', 'property_code', 'hams_inspection_interval_days']);
        $assets = DB::table('assets')->where('assets.company_id', $property)->whereNull('assets.deleted_at');
        $statuses = (clone $assets)->join('status_labels as s', 's.id', '=', 'assets.status_id')
            ->groupBy('s.id', 's.name', 's.deployable', 's.pending', 's.archived')
            ->selectRaw('s.id, s.name, s.deployable, s.pending, s.archived, count(*) as total')
            ->orderByDesc('total')->get();
        // Statuses that are not deployable, pending or archived are Snipe-IT's "undeployable" type, e.g. "For maintenance".
        $inRepair = $statuses->filter(fn ($status) => ! $status->deployable && ! $status->pending && ! $status->archived);

        $rooms = HamsInspectionController::rooms($property, null, $company->hams_inspection_interval_days);
        $due = $rooms->where('due', true)->sortBy('last_inspected_at')->values();
        $dueRooms = $due->take(self::LIST_SIZE);
        $floors = DB::table('locations')->whereIn('id', $dueRooms->pluck('parent_id'))->pluck('name', 'id');

        // An asset has an open defect while its latest inspection found it defective or missing.
        $defects = HamsInspectionController::latestConditions($property)->whereIn('r.result', ['defective', 'missing'])
            ->join('assets as a', 'a.id', '=', 'r.asset_id')->whereNull('a.deleted_at');

        return [
            'property' => $company,
            'assetCount' => (clone $assets)->count(),
            'assetsThisMonth' => (clone $assets)->where('assets.created_at', '>=', HamsTime::startOfDay(substr(HamsTime::today(), 0, 8).'01'))->count(),
            'roomCount' => $rooms->count(),
            'dueCount' => $due->count(),
            'overdueCount' => $due->filter(fn ($room) => $room->last_inspected_at !== null)->count(),
            'dueRooms' => $dueRooms->each(fn ($room) => $room->floor = $floors[$room->parent_id] ?? null),
            'defectCount' => (clone $defects)->count(),
            'oldestDefectAt' => (clone $defects)->min('i.submitted_at'),
            'inRepairCount' => (int) $inRepair->sum('total'),
            'inRepairStatusId' => $inRepair->count() === 1 ? $inRepair->first()->id : null,
            'statuses' => $statuses,
            'activity' => self::activity($property),
        ];
    }

    /**
     * The latest asset changes and room inspections of the property, newest first.
     */
    private static function activity(int $property): Collection
    {
        $assets = DB::table('hams_asset_history as h')->leftJoin('assets as a', 'a.id', '=', 'h.asset_id')
            ->where('h.company_id', $property)->orderByDesc('h.id')->limit(self::LIST_SIZE)
            ->get(['h.actor_name', 'h.action', 'a.asset_tag as subject', 'h.created_at']);
        $inspections = DB::table('hams_inspections as i')->leftJoin('locations as r', 'r.id', '=', 'i.room_id')
            ->where('i.company_id', $property)->orderByDesc('i.id')->limit(self::LIST_SIZE)
            ->get(['i.inspector_name as actor_name', DB::raw("'inspected' as action"), 'r.hams_room_number as subject', 'i.submitted_at as created_at']);

        return $assets->concat($inspections)->sortByDesc('created_at')->take(self::LIST_SIZE)->values();
    }
}
