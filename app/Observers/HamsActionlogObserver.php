<?php

namespace App\Observers;

use App\Models\Actionlog;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * HAMS history (FR-10): every activity log entry keeps the role its person had at that moment, so a later role
 * change never rewrites it, or "System" when nobody did it (scheduled jobs, imports, queues). The property comes from
 * Snipe-IT, which already stamps company_id on each entry from the record it is about.
 */
class HamsActionlogObserver
{
    private static bool $hasColumn = false;

    public function creating(Actionlog $log): void
    {
        // Old Snipe-IT migrations write entries before the hams_role column exists; only "yes" is remembered.
        self::$hasColumn = self::$hasColumn || Schema::hasColumn($log->getTable(), 'hams_role');
        if (! self::$hasColumn || $log->hams_role !== null) {
            return;
        }
        $actor = $log->created_by ? User::withTrashed()->find($log->created_by) : null;
        $log->hams_role = $actor ? self::roleOf($actor) : trans('hams.history.system');
    }

    /**
     * The HAMS role label of a person, as shown in history.
     */
    public static function roleOf(User $user): ?string
    {
        if ($user->hamsRole()) {
            return trans('general.hams_roles.'.$user->hamsRole());
        }

        return $user->isSuperUser() ? trans('hams.history.superuser') : null;
    }
}
