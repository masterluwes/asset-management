<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assets that inspectors find in a room and add from their open checklist, for the Property Admin to check, and
     * inspections that correct an earlier one.
     */
    public function up(): void
    {
        Schema::create('hams_found_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('asset_id')->index();
            $table->unsignedInteger('room_id');
            $table->unsignedBigInteger('checklist_id');
            // Made by the form, so sending it twice adds the asset once.
            $table->uuid('token')->unique();
            $table->unsignedInteger('added_by');
            $table->string('added_by_name');
            // new, moved (came from from_room_id) or unsure
            $table->string('source', 10);
            $table->unsignedInteger('from_room_id')->nullable();
            $table->timestamp('created_at');
            // Empty while the Property Admin still has to look at it.
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('checked_by')->nullable();
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('hams_staff_add_assets')->default(true);
        });
        // Registered by mistake: retired and left out of every count, but its history stays.
        Schema::table('assets', function (Blueprint $table) {
            $table->boolean('hams_mistake')->default(false);
        });
        Schema::table('hams_room_checklists', function (Blueprint $table) {
            $table->unsignedBigInteger('corrects_id')->nullable();
        });
        Schema::table('hams_inspections', function (Blueprint $table) {
            $table->unsignedBigInteger('corrects_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hams_inspections', function (Blueprint $table) {
            $table->dropColumn('corrects_id');
        });
        Schema::table('hams_room_checklists', function (Blueprint $table) {
            $table->dropColumn('corrects_id');
        });
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('hams_mistake');
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('hams_staff_add_assets');
        });
        Schema::dropIfExists('hams_found_assets');
    }
};
