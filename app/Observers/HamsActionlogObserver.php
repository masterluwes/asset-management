<?php

namespace App\Observers;

use App\Helpers\PermanentRecords;
use App\Models\Actionlog;
use App\Models\CompanyableScope;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * HAMS history (FR-10): every activity log entry keeps the role its person had at that moment, so a later role
 * change never rewrites it, or "System" when nobody did it (scheduled jobs, imports, queues). The property comes from
 * Snipe-IT, which already stamps company_id on each entry from the record it is about.
 */
class HamsActionlogObserver
{
    /**
     * What a history entry records; the database refuses changes to the same columns.
     */
    public const FACTS = ['action_type', 'created_by', 'hams_role', 'company_id', 'note', 'log_meta', 'created_at', 'action_date'];

    private static bool $hasColumn = false;

    public function creating(Actionlog $log): void
    {
        // Old Snipe-IT migrations write entries before the hams_role column exists; only "yes" is remembered.
        self::$hasColumn = self::$hasColumn || Schema::hasColumn($log->getTable(), 'hams_role');
        if (! self::$hasColumn || $log->hams_role !== null) {
            return;
        }
        // Without property isolation: it hides a Super Admin, who has no property, and the entry would say "System".
        $actor = $log->created_by ? User::withoutGlobalScope(CompanyableScope::class)->withTrashed()->find($log->created_by) : null;
        $log->hams_role = $actor ? self::roleOf($actor) : trans('hams.history.system');
    }

    /**
     * History is read-only (FR-10): what an entry records never changes; moving it on a user merge still works.
     */
    public function updating(Actionlog $log): void
    {
        // Snipe-IT fills in a missing property, and adds details to the entry its own save has just written.
        $allowed = array_merge($log->getOriginal('company_id') === null ? ['company_id'] : [], $log->wasRecentlyCreated ? ['log_meta'] : []);
        if ($log->isDirty(array_diff(self::FACTS, $allowed))) {
            PermanentRecords::refuse('change history entry #'.$log->id);
        }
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
