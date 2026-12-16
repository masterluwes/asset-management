<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HAMS floors and rooms reuse Snipe-IT locations: a floor is a top-level location of a property
 * and a room is a location whose parent is a floor. The triggers keep that shape even for
 * writes that bypass the HAMS screens (native Snipe-IT pages, imports, the API).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('hams_type', 10)->nullable()->index();
            $table->unsignedSmallInteger('hams_sort_order')->nullable();
            $table->string('hams_room_number', 20)->nullable();
            // Upper-cased room number without spaces; cleared when a room is removed so the number can be reused.
            $table->string('hams_room_key', 20)->nullable();
            $table->string('hams_room_type', 20)->nullable();
            $table->boolean('hams_out_of_service')->default(false);
            $table->boolean('hams_used')->default(false);
            $table->unique(['company_id', 'hams_room_key']);
        });

        Schema::create('hams_location_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('location_id')->index();
            $table->unsignedInteger('actor_id');
            $table->string('actor_name');
            $table->string('role');
            $table->string('action');
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->timestamp('created_at');
        });

        // The triggers use MySQL syntax; on other drivers the controllers enforce the same rules.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $prefix = DB::getTablePrefix();
        $locations = $prefix.'locations';
        $shape = "
            IF NEW.parent_id IS NOT NULL AND EXISTS (SELECT 1 FROM {$locations} p WHERE p.id=NEW.parent_id AND p.hams_type='room') THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='A location cannot be placed inside a room';
            END IF;
            IF NEW.hams_type='floor' AND (NEW.parent_id IS NOT NULL OR NEW.company_id IS NULL) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='A floor belongs directly to one property';
            END IF;
            IF NEW.hams_type='room' AND NOT EXISTS (SELECT 1 FROM {$locations} p WHERE p.id=NEW.parent_id
                AND p.hams_type='floor' AND p.company_id<=>NEW.company_id AND p.deleted_at IS NULL) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='A room belongs to one floor of its property';
            END IF;";
        DB::unprepared("CREATE TRIGGER {$prefix}hams_location_insert BEFORE INSERT ON {$locations}
            FOR EACH ROW BEGIN {$shape} END");
        DB::unprepared("CREATE TRIGGER {$prefix}hams_location_update BEFORE UPDATE ON {$locations}
            FOR EACH ROW BEGIN
            IF OLD.hams_type IS NOT NULL AND (NOT (NEW.hams_type <=> OLD.hams_type) OR NOT (NEW.company_id <=> OLD.company_id)
                OR NOT (NEW.parent_id <=> OLD.parent_id) OR NOT (BINARY NEW.hams_room_number <=> BINARY OLD.hams_room_number)
                OR (OLD.hams_used AND NOT NEW.hams_used)) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Protected HAMS location';
            END IF;
            IF OLD.hams_type IS NOT NULL AND OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL AND (OLD.hams_used
                OR EXISTS (SELECT 1 FROM {$locations} c WHERE c.parent_id=OLD.id AND c.deleted_at IS NULL)) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Only an empty, never-used floor or room can be removed';
            END IF;
            IF OLD.hams_type IS NULL THEN {$shape} END IF;
            END");
        DB::unprepared("CREATE TRIGGER {$prefix}hams_location_delete BEFORE DELETE ON {$locations}
            FOR EACH ROW BEGIN IF OLD.hams_type IS NOT NULL THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='HAMS floors and rooms are removed, never deleted';
            END IF; END");

        // Assets go in a room of their own property, never directly on a floor.
        foreach (['INSERT', 'UPDATE'] as $event) {
            DB::unprepared("CREATE TRIGGER {$prefix}hams_asset_room_{$event} BEFORE {$event} ON {$prefix}assets
                FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM {$locations} l WHERE l.id IN (NEW.location_id, NEW.rtd_location_id)
                    AND (l.hams_type='floor' OR (l.hams_type='room' AND NOT (l.company_id <=> NEW.company_id)))) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Assets can only be placed in a room of their property';
                END IF;
                END");
            DB::unprepared("CREATE TRIGGER {$prefix}hams_asset_used_{$event} AFTER {$event} ON {$prefix}assets
                FOR EACH ROW UPDATE {$locations} SET hams_used=1
                WHERE id IN (NEW.location_id, NEW.rtd_location_id) AND hams_type IS NOT NULL AND hams_used=0");
        }

        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::unprepared("CREATE TRIGGER {$prefix}hams_location_history_{$event} BEFORE {$event} ON {$prefix}hams_location_history
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='History is append only'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $prefix = DB::getTablePrefix();
            foreach (['location_insert', 'location_update', 'location_delete', 'asset_room_INSERT', 'asset_room_UPDATE',
                'asset_used_INSERT', 'asset_used_UPDATE', 'location_history_UPDATE', 'location_history_DELETE'] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$prefix}hams_{$trigger}");
            }
        }
        Schema::dropIfExists('hams_location_history');
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'hams_room_key']);
            $table->dropIndex(['hams_type']);
            $table->dropColumn(['hams_type', 'hams_sort_order', 'hams_room_number', 'hams_room_key', 'hams_room_type',
                'hams_out_of_service', 'hams_used']);
        });
    }
};
