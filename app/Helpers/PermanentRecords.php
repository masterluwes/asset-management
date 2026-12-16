<?php

namespace App\Helpers;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Throwable;

/**
 * HAMS permanent records (TI2-34): inspections, their results and history cannot be changed or deleted by anyone.
 * Every refused attempt is written to the history with who tried, what, and when (TI2-152).
 */
class PermanentRecords
{
    /**
     * Snipe-IT commands that remove records or history; they refuse to run (TI2-150).
     */
    public const DISABLED_COMMANDS = [
        'snipeit:purge', 'snipeit:clean-up-action-logs', 'snipeit:orphan-action-logs',
        'snipeit:remove-invalid-upload-delete-action-log-items', 'snipeit:checkin-delete-all', 'snipeit:checkin-delete-items',
    ];

    /**
     * Messages of the database rules that refuse a statement (TI2-149, TI2-151).
     */
    private const DATABASE_REFUSALS = [
        'Inspection records are permanent', 'History cannot be deleted', 'History cannot be hidden', 'Linked to inspection records or history',
    ];

    public static function refuse(string $attempt): never
    {
        self::record($attempt);
        abort(403, trans('hams/records.refused'));
    }

    public static function record(string $attempt): void
    {
        $log = new Actionlog;
        $log->created_by = auth()->id();
        // Filed under the user who tried, so it also shows in that user's history; 0 for a console run.
        $log->item_type = User::class;
        $log->item_id = auth()->id() ?? 0;
        // A console run has no signed-in user, so name the operating system account instead.
        $log->note = auth()->check() || ! app()->runningInConsole()
            ? $attempt
            : $attempt.' (console: '.(getenv('USERNAME') ?: getenv('USER') ?: 'unknown').')';
        $log->logaction(ActionType::ChangeRefused);
    }

    /**
     * An edit or delete request for inspections or history, which no route accepts.
     */
    public static function isChangeRequest(Request $request): bool
    {
        return in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true) && $request->is('inspections*', '*/history');
    }

    /**
     * The message of a database rule that refused a statement, or null for any other error.
     */
    public static function databaseRefusal(Throwable $e): ?string
    {
        $message = $e instanceof QueryException && ($e->errorInfo[0] ?? null) === '45000' ? ($e->errorInfo[2] ?? '') : '';

        return in_array($message, self::DATABASE_REFUSALS, true) ? $message : null;
    }
}
