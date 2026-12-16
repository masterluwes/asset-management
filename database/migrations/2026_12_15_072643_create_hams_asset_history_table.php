<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HAMS asset history (FR-04, FR-05): registration, edits with old and new values, moves, retirement and
 * reinstatement, with the actor, role, reason and time. Append-only, like the property and location history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hams_asset_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('asset_id')->index();
            $table->unsignedInteger('actor_id');
            $table->string('actor_name');
            $table->string('role');
            $table->string('action', 20);
            // {"Field": {"old": ..., "new": ...}} for edits; ids needed to undo a retirement go in "meta".
            $table->json('changes')->nullable();
            $table->string('summary')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at');
        });

        // The triggers use MySQL syntax; on other drivers the controllers are the only writers.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $prefix = DB::getTablePrefix();
        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::unprepared("CREATE TRIGGER {$prefix}hams_asset_history_{$event} BEFORE {$event} ON {$prefix}hams_asset_history
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='History is append only'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $prefix = DB::getTablePrefix();
            foreach (['UPDATE', 'DELETE'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$prefix}hams_asset_history_{$event}");
            }
        }
        Schema::dropIfExists('hams_asset_history');
    }
};
