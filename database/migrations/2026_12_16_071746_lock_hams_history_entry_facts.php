<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Read-only history (FR-10): the database refuses any change to what a history entry records (what was done, by whom,
 * their role, when, the property, the note and details), whoever sends the statement. Snipe-IT can still move entries
 * to the kept user when users are merged and rename the record type (item_id, item_type, target_id), fill in a missing property and add details, never
 * rewrite or remove them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The trigger uses MySQL syntax; on other drivers the app is the only guard.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $prefix = DB::getTablePrefix();
        $changed = implode(' OR ', array_map(fn (string $column) => "NOT (OLD.$column <=> NEW.$column)", ['action_type', 'created_by', 'hams_role', 'note', 'created_at', 'action_date']))
            // Snipe-IT fills in a missing property, and adds details to an entry (a user's company or group change).
            .' OR (OLD.company_id IS NOT NULL AND NOT (OLD.company_id <=> NEW.company_id))'
            .' OR (OLD.log_meta IS NOT NULL AND NOT (OLD.log_meta <=> NEW.log_meta) AND NOT (CASE WHEN JSON_VALID(OLD.log_meta) AND JSON_VALID(NEW.log_meta)'
            .' THEN JSON_CONTAINS(NEW.log_meta, OLD.log_meta) ELSE 0 END))';
        DB::unprepared("CREATE TRIGGER {$prefix}hams_action_logs_no_edit BEFORE UPDATE ON {$prefix}action_logs
            FOR EACH ROW BEGIN IF $changed THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='History cannot be changed';
            END IF; END");
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.DB::getTablePrefix().'hams_action_logs_no_edit');
        }
    }
};
