<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permanent inspection records (TI2-34, TI2-149, TI2-151): the database refuses any change or deletion of inspections and
 * their results, and any deletion or hiding (soft delete) of history entries, whoever sends the statement.
 * Other history updates stay allowed, because Snipe-IT moves log entries when users are merged.
 */
return new class extends Migration
{
    private const TRIGGERS = ['inspections_UPDATE', 'inspections_DELETE', 'inspection_results_UPDATE', 'inspection_results_DELETE',
        'action_logs_no_delete', 'action_logs_no_hide', 'asset_links', 'user_links'];

    public function up(): void
    {
        // The triggers use MySQL syntax; on other drivers the app is the only guard.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $prefix = DB::getTablePrefix();
        foreach (['inspections', 'inspection_results'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $event) {
                DB::unprepared("CREATE TRIGGER {$prefix}hams_{$table}_{$event} BEFORE {$event} ON {$prefix}hams_{$table}
                    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Inspection records are permanent'");
            }
        }
        DB::unprepared("CREATE TRIGGER {$prefix}hams_action_logs_no_delete BEFORE DELETE ON {$prefix}action_logs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='History cannot be deleted'");
        DB::unprepared("CREATE TRIGGER {$prefix}hams_action_logs_no_hide BEFORE UPDATE ON {$prefix}action_logs
            FOR EACH ROW BEGIN IF OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='History cannot be hidden';
            END IF; END");

        // TI2-151: links from inspections and history restrict, never cascade. Floors, rooms and properties already
        // refuse deletion; assets and users that an inspection or history entry names refuse it too.
        $linked = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Linked to inspection records or history'";
        DB::unprepared("CREATE TRIGGER {$prefix}hams_asset_links BEFORE DELETE ON {$prefix}assets
            FOR EACH ROW BEGIN IF EXISTS (SELECT 1 FROM {$prefix}hams_inspection_results WHERE asset_id=OLD.id)
                OR EXISTS (SELECT 1 FROM {$prefix}hams_asset_history WHERE asset_id=OLD.id) THEN {$linked}; END IF; END");
        DB::unprepared("CREATE TRIGGER {$prefix}hams_user_links BEFORE DELETE ON {$prefix}users
            FOR EACH ROW BEGIN IF EXISTS (SELECT 1 FROM {$prefix}hams_inspections WHERE inspector_id=OLD.id)
                OR EXISTS (SELECT 1 FROM {$prefix}hams_room_checklists WHERE opened_by=OLD.id)
                OR EXISTS (SELECT 1 FROM {$prefix}hams_asset_history WHERE actor_id=OLD.id)
                OR EXISTS (SELECT 1 FROM {$prefix}hams_location_history WHERE actor_id=OLD.id)
                OR EXISTS (SELECT 1 FROM {$prefix}hams_property_history WHERE actor_id=OLD.id) THEN {$linked}; END IF; END");
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $prefix = DB::getTablePrefix();
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$prefix}hams_{$trigger}");
        }
    }
};
