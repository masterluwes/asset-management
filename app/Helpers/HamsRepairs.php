<?php

namespace App\Helpers;

use App\Http\Controllers\HamsAssetController;
use App\Http\Controllers\HamsAssetRecordController;
use App\Http\Controllers\HamsInspectionController;
use App\Models\Statuslabel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where an asset is between "something is wrong" and "back in use". Every list, count and badge reads the state from here:
 * send (waiting for repair), repair (in repair), missing, retired, or ok.
 */
class HamsRepairs
{
    private const REPAIR_STATUS = ['deployable' => 0, 'pending' => 0, 'archived' => 0];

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
        return ['latest.condition', 'latest.condition_at', 'latest.condition_found_at', 'latest.condition_note', 'latest.condition_by', 'latest.condition_inspection',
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

    /** In repair, but an inspection after it was sent could not find it. The asset has the columns of columns(). */
    public static function missingInRepair(object $asset): bool
    {
        return $asset->state === 'repair' && $asset->condition === 'missing' && (! $asset->sent_at || $asset->condition_found_at > $asset->sent_at);
    }

    /** Problems reported and not sent for repair yet, by asset id. */
    public static function reported(int $property, array $assets): Collection
    {
        return self::open($property)->whereIn('asset_id', $assets)->whereNull('sent_at')->whereNotNull('reported_at')
            ->get(['id', 'asset_id', 'problem', 'reported_at', 'reported_by_name'])->keyBy('asset_id');
    }

    /**
     * Staff inspected assets that Maintenance had fixed before the checklist was opened: working puts them back in use,
     * defective returns them to Maintenance.
     *
     * @param  array<int|string, string>  $results  asset id => result
     * @return array<int, int> the returned assets
     */
    public static function checkedByInspection(int $property, array $results, string $openedAt): array
    {
        $fixed = self::open($property)->whereIn('asset_id', array_keys($results))->where('fixed_at', '<', $openedAt)->pluck('asset_id', 'id');
        $returned = [];
        foreach ($fixed as $repair => $asset) {
            $record = HamsAssetRecordController::details(HamsAssetRecordController::asset($property, $asset, true));
            // Read again under a lock: someone may have checked or returned it since.
            $still = DB::table('hams_repairs')->where('id', $repair)->lockForUpdate()->first(['fixed_at', 'closed_at']);
            if ($record->state !== 'repair' || ! $still->fixed_at || $still->closed_at) {
                continue;
            }
            if ($results[$asset] === 'working') {
                self::backInUse($property, $record, trans('hams/repairs.found_working'));
            } elseif ($results[$asset] === 'defective') {
                self::reopen($property, $asset, $record->condition_note);
                $returned[] = (int) $asset;
            }
        }

        return $returned;
    }

    /** Closes the repair or problem and gives the asset the status it had before. The asset has the columns of details(). */
    public static function backInUse(int $property, object $asset, ?string $reason = null): void
    {
        $open = self::open($property)->where('asset_id', $asset->id)->first(['id', 'previous_status_id']);
        if (! $open) {
            DB::table('hams_repairs')->insert(['company_id' => $property, 'asset_id' => $asset->id, 'problem' => $asset->condition_note]);
        }
        self::close($property, $asset->id);
        $status = null;
        if ($asset->state === 'repair') {
            $usable = HamsAssetController::statuses()->where('deployable', 1);
            $status = (clone $usable)->where('id', $open?->previous_status_id)->first(['id', 'name'])
                ?? $usable->orderByRaw("CASE WHEN name = 'In use' THEN 0 ELSE 1 END")->orderBy('id')->first(['id', 'name']);
        }
        if ($status) {
            DB::table('assets')->where('id', $asset->id)->update(['status_id' => $status->id, 'updated_at' => now()]);
        }
        HamsAssetRecordController::record($property, $asset->id, 'back_in_use',
            $status ? ['Status' => ['old' => $asset->status, 'new' => $status->name]] : null, null, $reason);
    }

    /** The repair did not work, so it is to be done again; the first try stays in the history. */
    public static function reopen(int $property, int $asset, ?string $note): void
    {
        // Found first: MySQL cannot update a table through a query on itself.
        $open = self::open($property)->where('asset_id', $asset)->value('id');
        DB::table('hams_repairs')->where('id', $open)->update(['started_at' => null, 'started_by_name' => null, 'fixed_at' => null, 'fixed_by_name' => null, 'fixed_note' => null]
            + ($note ? ['problem' => mb_substr($note, 0, 500)] : []));
        HamsAssetRecordController::record($property, $asset, 'repair_reopened', null, null, $note);
    }

    /** An inspection that finds the assets working answers the problems its checklist showed; a later report stays open. */
    public static function foundWorking(int $property, array $assets, string $openedAt): void
    {
        $reported = self::reported($property, $assets)->where('reported_at', '<', $openedAt)->pluck('asset_id', 'id');
        DB::table('hams_repairs')->whereIn('id', $reported->keys())->update(['closed_at' => now(), 'closed_by_name' => self::me()]);
        foreach ($reported as $asset) {
            HamsAssetRecordController::record($property, $asset, 'back_in_use', null, null, trans('hams/repairs.found_working'));
        }
    }

    public static function close(int $property, int $asset): void
    {
        DB::table('hams_repairs')->where('company_id', $property)->where('asset_id', $asset)->whereNull('closed_at')
            ->update(['closed_at' => now(), 'closed_by_name' => self::me()]);
    }

    /** Whether this status means "in repair". */
    public static function isRepairStatus(?int $status): bool
    {
        return DB::table('status_labels')->where('id', $status)->where(self::REPAIR_STATUS)->exists();
    }

    /** The status of an asset that is in repair, e.g. "For maintenance"; null when the installation has none. */
    public static function status(): ?object
    {
        return DB::table('status_labels')->whereNull('deleted_at')->where(self::REPAIR_STATUS)->orderBy('id')->first(['id', 'name']);
    }

    /** The same status for sending an asset; a new installation has none yet, so it is added the first time. */
    public static function statusToSend(): object
    {
        return self::status() ?? (object) Statuslabel::forceCreate(['name' => 'For maintenance', 'created_by' => auth()->id()] + self::REPAIR_STATUS)->only(['id', 'name']);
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
