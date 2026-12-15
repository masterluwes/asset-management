<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Room inspections (TI2-30): each property's inspection interval, the checklists opened for a room
 * with the assets they loaded, and the submitted inspections that TI2-31 fills in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedSmallInteger('hams_inspection_interval_days')->default(30);
        });

        Schema::create('hams_room_checklists', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('room_id');
            $table->unsignedInteger('opened_by');
            $table->string('opened_by_name');
            // Asset ids in the order they were shown, so submit can tell whether the room changed.
            $table->json('asset_ids');
            $table->timestamp('opened_at');
            $table->index(['room_id', 'opened_at']);
        });

        Schema::create('hams_inspections', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('room_id');
            // One inspection per checklist, so a repeated submit cannot save a second copy.
            $table->unsignedBigInteger('checklist_id')->unique();
            $table->unsignedInteger('inspector_id');
            $table->string('inspector_name');
            $table->timestamp('submitted_at');
            $table->index(['room_id', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hams_inspections');
        Schema::dropIfExists('hams_room_checklists');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('hams_inspection_interval_days');
        });
    }
};
