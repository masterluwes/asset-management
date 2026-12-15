<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('property_code', 10)->nullable()->unique();
            $table->boolean('property_active')->default(true);
            $table->boolean('property_code_locked')->default(false);
        });

        Schema::create('hams_property_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('actor_id');
            $table->string('actor_name');
            $table->string('role');
            $table->string('action');
            $table->json('old_value')->nullable();
            $table->json('new_value');
            $table->text('reason')->nullable();
            $table->timestamp('created_at');
        });

        // The triggers use MySQL syntax; on other drivers the controllers enforce the same rules.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // The lock survives transfers, detaching the last member and soft deletes.
        $prefix = DB::getTablePrefix();
        foreach (['company_user', 'assets'] as $table) {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::unprepared("CREATE TRIGGER {$prefix}hams_lock_{$table}_{$event} AFTER {$event} ON {$prefix}{$table}
                    FOR EACH ROW BEGIN
                    IF NEW.company_id IS NOT NULL THEN
                        UPDATE {$prefix}companies SET property_code_locked=1
                        WHERE id=NEW.company_id AND property_code IS NOT NULL AND property_code_locked=0;
                    END IF;
                    END");
            }
        }
        DB::unprepared("CREATE TRIGGER {$prefix}hams_property_guard BEFORE UPDATE ON {$prefix}companies
            FOR EACH ROW BEGIN
            IF OLD.property_code IS NOT NULL AND (NEW.deleted_at IS NOT NULL OR NEW.parent_id IS NOT NULL
                OR NEW.property_code IS NULL OR (OLD.property_code_locked AND
                (NEW.property_code_locked=0 OR BINARY NEW.property_code <> BINARY OLD.property_code))) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Protected HAMS property';
            END IF;
            END");
        DB::unprepared("CREATE TRIGGER {$prefix}hams_no_delete BEFORE DELETE ON {$prefix}companies
            FOR EACH ROW BEGIN IF OLD.property_code IS NOT NULL THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Properties cannot be deleted';
            END IF; END");
        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::unprepared("CREATE TRIGGER {$prefix}hams_history_{$event} BEFORE {$event} ON {$prefix}hams_property_history
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='History is append only'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $prefix = DB::getTablePrefix();
            foreach (['lock_company_user_INSERT', 'lock_company_user_UPDATE', 'lock_assets_INSERT', 'lock_assets_UPDATE',
                'property_guard', 'no_delete', 'history_UPDATE', 'history_DELETE'] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$prefix}hams_{$trigger}");
            }
        }
        Schema::dropIfExists('hams_property_history');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['property_code', 'property_active', 'property_code_locked']);
        });
    }
};
