<?php

namespace App\Helpers;

use App\Http\Controllers\HamsInspectionController;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Where an asset is between "something is wrong" and "back in use". Every list, count and badge reads the state from here:
 * send (to send for repair), repair (in repair), missing, retired, or ok.
 */
class HamsRepairs
{
    public const STATES = ['send', 'repair', 'missing', 'never', 'retired'];

    /** What a list of assets needs to show the state; see select() for the columns. The query has status_labels joined. */
    public static function join(Builder $assets, int $property): Builder
    {
        return $assets->leftJoinSub(HamsInspectionController::latestConditions($property), 'latest', 'latest.asset_id', '=', 'assets.id')
            ->leftJoinSub(self::open($property), 'fix', 'fix.asset_id', '=', 'assets.id');
    }

    /** @return array<int, mixed> */
    public static function columns(): array
    {
        return ['latest.condition', 'latest.condition_at', 'latest.condition_note', 'latest.condition_by', 'latest.condition_inspection',
            'fix.problem', 'fix.urgent', 'fix.room_blocked',  'fix.reported_at', 'fix.reported_by_name', 'fix.sent_at', 'fix.sent_by_name',
            'fix.started_at', 'fix.started_by_name', 'fix.fixed_at', 'fix.fixed_by_name', 'fix.fixed_note',
            // The photo of the report, else the one from the inspection.
            DB::raw('COALESCE('.DB::getTablePrefix().'fix.photo, '.DB::getTablePrefix().'latest.condition_photo) as problem_photo'),
            DB::raw(self::state().' as state'), DB::raw(self::since().' as since')];
    }

    public static function state(): string
    {
        $p = DB::getTablePrefix();

        return "CASE WHEN {$p}status_labels.archived = 1 THEN 'retired'
            WHEN {$p}status_labels.deployable = 0 AND {$p}status_labels.pending = 0 THEN 'repair'
            WHEN {$p}latest.condition = 'missing' THEN 'missing'
            WHEN {$p}latest.condition = 'defective' OR ({$p}fix.asset_id IS NOT NULL AND {$p}fix.sent_at IS NULL) THEN 'send'
            ELSE 'ok' END";
    }

    /** Since when it has been in that state. */
    public static function since(): string
    {
        $p = DB::getTablePrefix();

        return "CASE WHEN {$p}status_labels.deployable = 0 AND {$p}status_labels.pending = 0 THEN {$p}fix.sent_at
            WHEN {$p}latest.condition = 'missing' THEN {$p}latest.condition_at
            WHEN {$p}fix.sent_at IS NULL THEN COALESCE({$p}fix.reported_at, {$p}latest.condition_at) ELSE {$p}latest.condition_at END";
    }

    /** The repair of each asset that is not closed yet. */
    public static function open(int $property): Builder
    {
        return DB::table('hams_repairs')->whereIn('id', DB::table('hams_repairs')->selectRaw('MAX(id)')
            ->where('company_id', $property)->whereNull('closed_at')->groupBy('asset_id'));
    }

    /** When an asset was last put back in use; an older inspection result no longer counts after that. */
    public static function closed(int $property): Builder
    {
        return DB::table('hams_repairs')->selectRaw('asset_id, MAX(closed_at) as closed_at')
            ->where('company_id', $property)->whereNotNull('closed_at')->groupBy('asset_id');
    }

    public static function close(int $property, int $asset): void
    {
        DB::table('hams_repairs')->where('company_id', $property)->where('asset_id', $asset)->whereNull('closed_at')
            ->update(['closed_at' => now(), 'closed_by_name' => self::me()]);
    }

    /** The status of an asset that is in repair, e.g. "For maintenance"; null when the installation has none. */
    public static function status(): ?object
    {
        return DB::table('status_labels')->whereNull('deleted_at')->where(['deployable' => 0, 'pending' => 0, 'archived' => 0])->orderBy('id')->first(['id', 'name']);
    }

    /** "21 days", "Today". */
    public static function days(?string $since): ?string
    {
        if (! $since) {
            return null;
        }
        $days = self::dayCount($since);

        return $days === 0 ? trans('hams/repairs.today') : trans_choice('hams/repairs.days', $days, ['count' => $days]);
    }

    public static function dayCount(string $since): int
    {
        return (int) HamsTime::local($since)->startOfDay()->diffInDays(HamsTime::local(now())->startOfDay());
    }

    public static function me(): string
    {
        return auth()->user()->display_name ?: auth()->user()->getFullNameAttribute();
    }
}
