<?php

namespace App\Actions\Hams;

use App\Helpers\HamsRepairs;
use App\Http\Controllers\HamsInspectionController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What needs action at a property today: problems, missing assets, repairs and rooms due, all from its own records.
 */
class BuildPropertyDashboardAction
{
    public const LIST_SIZE = 6;

    private const ACTIVITY_SIZE = 30;

    /**
     * @param  bool  $placedOnly  only assets placed in a room, as the Staff and Maintenance asset list does
     * @param  int|null  $inspector  shows this person's own floors only, when floors are assigned to them
     * @return array{property: object, assetCount: int, roomCount: int, send: Collection, missing: Collection, repair: Collection, fixed: Collection, dueRooms: Collection, overdueCount: int, neverCount: int, myFloors: Collection, nothingToInspect: bool, rooms: Collection}
     */
    public static function run(int $property, bool $placedOnly = false, ?int $inspector = null): array
    {
        $company = DB::table('companies')->where('id', $property)->first(['name', 'property_code', 'hams_inspection_interval_days']);
        $assets = DB::table('assets')->join('status_labels', 'status_labels.id', '=', 'assets.status_id')->where('status_labels.archived', 0)
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')->where('assets.hams_mistake', false)
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')->where('room.hams_type', 'room')->whereNull('room.deleted_at'))
            ->when($placedOnly, fn ($query) => $query->whereNotNull('room.id'));
        // Urgent first, then the longest waiting.
        $problems = HamsRepairs::join(clone $assets, $property)->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->whereRaw(HamsRepairs::state()." <> 'ok'")
            ->get(['assets.id', 'assets.asset_tag', 'assets.name', 'assets.location_id', 'models.name as model', 'room.hams_room_number as room', 'floor.name as floor', ...HamsRepairs::columns()])
            ->sortBy([fn ($a, $b) => (int) $b->urgent <=> (int) $a->urgent, fn ($a, $b) => ($a->since ?? '9') <=> ($b->since ?? '9'), ['id', 'asc']])
            ->groupBy('state')->map->values();
        $repair = $problems->get('repair', collect());

        $myFloors = $inspector ? DB::table('hams_floor_staff')->where('company_id', $property)->where('user_id', $inspector)->pluck('floor_id') : collect();
        $rooms = HamsInspectionController::rooms($property, null, $company->hams_inspection_interval_days, true);
        $withProblems = $problems->flatten(1)->pluck('location_id')->filter()->flip();
        $rooms->each(function ($room) use ($withProblems) {
            $room->hasProblem = isset($withProblems[$room->id]);
        });
        $due = HamsInspectionController::dueFirst($rooms)->when($myFloors->isNotEmpty(), fn ($due) => $due->whereIn('parent_id', $myFloors)->values());

        return [
            'property' => $company,
            'assetCount' => $assets->count(),
            'roomCount' => $rooms->count(),
            'send' => $problems->get('send', collect()),
            'missing' => $problems->get('missing', collect()),
            'repair' => $repair->whereNull('fixed_at')->values(),
            'fixed' => $repair->whereNotNull('fixed_at')->values(),
            'dueRooms' => $due,
            'overdueCount' => $due->whereNotNull('last_inspected_at')->count(),
            'neverCount' => $due->whereNull('last_inspected_at')->count(),
            'myFloors' => $myFloors,
            'nothingToInspect' => $rooms->sum('asset_count') === 0,
            'rooms' => $rooms,
        ];
    }

    /**
     * The latest asset changes and room inspections of the property, newest first.
     */
    public static function activity(int $property): Collection
    {
        $assets = DB::table('hams_asset_history as h')->leftJoin('assets as a', 'a.id', '=', 'h.asset_id')
            ->where('h.company_id', $property)->orderByDesc('h.id')->limit(self::ACTIVITY_SIZE)
            ->get(['h.actor_name', 'h.action', 'a.asset_tag as subject', 'h.created_at', 'h.asset_id', DB::raw('null as inspection_id')]);
        $inspections = DB::table('hams_inspections as i')->leftJoin('locations as r', 'r.id', '=', 'i.room_id')
            ->where('i.company_id', $property)->orderByDesc('i.id')->limit(self::ACTIVITY_SIZE)
            ->get(['i.inspector_name as actor_name', DB::raw("'inspected' as action"), 'r.hams_room_number as subject', 'i.submitted_at as created_at', DB::raw('null as asset_id'), 'i.id as inspection_id']);

        return $assets->concat($inspections)->sortByDesc('created_at')->take(self::ACTIVITY_SIZE)->values();
    }
}
