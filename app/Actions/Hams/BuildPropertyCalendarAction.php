<?php

namespace App\Actions\Hams;

use App\Helpers\HamsTime;
use App\Http\Controllers\HamsInspectionController;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What happens on each Manila day of one month in a property, all read from its own records; the calendar stores nothing.
 * shortcut: repairs are the days an asset was set to a repair status; add their planned dates when repairs are built (TI2-38 to 44).
 */
class BuildPropertyCalendarAction
{
    /**
     * @param  array<int, string>  $kinds  any of due, done, repair, warranty and records
     * @return Collection<int|string, Collection<int, mixed>> entries by date, then by kind; every entry has a total
     */
    public static function run(int $property, CarbonImmutable $month, array $kinds): Collection
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();

        return collect($kinds)
            ->flatMap(fn (string $kind) => (match ($kind) {
                'due' => self::due($property),
                'done' => self::done($property, $from, $to),
                'repair' => self::repair($property, $from, $to),
                'warranty' => self::warranty($property),
                default => self::records($property, $from, $to),
            })->each(function (object $entry) use ($kind) {
                $entry->kind = $kind;
                $entry->total ??= 1;
            }))
            ->filter(fn (object $entry) => $entry->date >= $from && $entry->date <= $to)
            ->groupBy(['date', 'kind']);
    }

    /** Rooms on the day their next inspection is due. A room that is late or was never inspected is due today; one without assets is never due. */
    private static function due(int $property): Collection
    {
        $interval = (int) DB::table('companies')->where('id', $property)->value('hams_inspection_interval_days');
        $floors = DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->pluck('name', 'id');
        $today = HamsTime::today();

        return HamsInspectionController::rooms($property, null, $interval)->where('asset_count', '>', 0)->each(function (object $room) use ($interval, $floors, $today) {
            $room->floor = $floors[$room->parent_id] ?? null;
            $next = $room->last_inspected_at ? HamsTime::local($room->last_inspected_at)->addDays($interval)->toDateString() : $today;
            $room->date = max($next, $today);
        });
    }

    private static function done(int $property, string $from, string $to): Collection
    {
        return DB::table('hams_inspections as i')->leftJoin('locations as r', 'r.id', '=', 'i.room_id')->where('i.company_id', $property)
            ->whereBetween('i.submitted_at', [HamsTime::startOfDay($from), HamsTime::endOfDay($to)])->orderBy('i.submitted_at')
            ->get(['i.id', 'i.inspector_name', 'i.submitted_at', 'r.hams_room_number as room'])
            ->each(fn (object $inspection) => $inspection->date = HamsTime::local($inspection->submitted_at)->toDateString());
    }

    /** Assets set to a repair status, on the day it happened. */
    private static function repair(int $property, string $from, string $to): Collection
    {
        // Not deployable, pending or archived is Snipe-IT's "undeployable" type, e.g. "For maintenance", as on the dashboard.
        $repairStatuses = DB::table('status_labels')->where('deployable', 0)->where('pending', 0)->where('archived', 0)->pluck('name');

        return self::history($property, $from, $to)->where('h.changes', 'like', '%"Status"%')->orderBy('h.id')
            ->leftJoin('assets as a', 'a.id', '=', 'h.asset_id')->leftJoin('models as m', 'm.id', '=', 'a.model_id')
            ->get(['h.asset_id', 'h.actor_name', 'h.changes', 'h.created_at', 'a.asset_tag', 'a.name', 'm.name as model'])
            ->filter(fn (object $entry) => $repairStatuses->contains(json_decode($entry->changes, true)['Status']['new'] ?? null))
            ->each(fn (object $entry) => $entry->date = HamsTime::local($entry->created_at)->toDateString());
    }

    /** Warranties that end this month; retired assets no longer need theirs. */
    private static function warranty(int $property): Collection
    {
        return DB::table('assets as a')->leftJoin('models as m', 'm.id', '=', 'a.model_id')->leftJoin('status_labels as s', 's.id', '=', 'a.status_id')
            ->where('a.company_id', $property)->whereNull('a.deleted_at')->where(fn ($query) => $query->whereNull('s.archived')->orWhere('s.archived', 0))
            ->whereNotNull('a.purchase_date')->where('a.warranty_months', '>', 0)->orderBy('a.id')
            ->get(['a.id as asset_id', 'a.asset_tag', 'a.name', 'm.name as model', 'a.purchase_date', 'a.warranty_months'])
            // As on the asset page: the purchase date plus the warranty months.
            ->each(fn (object $asset) => $asset->date = Carbon::parse($asset->purchase_date)->addMonths((int) $asset->warranty_months)->toDateString());
    }

    /** How many assets were registered, moved, edited and so on each day; History has the full entries. */
    private static function records(int $property, string $from, string $to): Collection
    {
        return self::history($property, $from, $to)->get(['h.action', 'h.created_at'])
            ->groupBy([fn (object $entry) => HamsTime::local($entry->created_at)->toDateString(), 'action'])
            ->flatMap(fn (Collection $actions, string $date) => $actions->map(
                fn (Collection $entries, string $action) => (object) ['date' => $date, 'action' => $action, 'total' => $entries->count()])->values());
    }

    private static function history(int $property, string $from, string $to): Builder
    {
        return DB::table('hams_asset_history as h')->where('h.company_id', $property)
            ->whereBetween('h.created_at', [HamsTime::startOfDay($from), HamsTime::endOfDay($to)]);
    }
}
