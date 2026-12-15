<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Submitted room inspections (TI2-31): each asset's Working, Defective or Missing result and note,
 * with the asset's tag, model and room as they were at the time of the inspection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hams_inspections', function (Blueprint $table) {
            $table->string('inspector_role', 20)->after('inspector_name');
        });

        Schema::create('hams_inspection_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inspection_id')->index();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('asset_id');
            $table->string('result', 10);
            $table->text('note')->nullable();
            $table->string('asset_tag');
            $table->string('model_name')->nullable();
            $table->string('room_number', 20);
            $table->string('floor_name')->nullable();
            $table->timestamp('created_at');
            $table->index(['asset_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hams_inspection_results');
        Schema::table('hams_inspections', function (Blueprint $table) {
            $table->dropColumn('inspector_role');
        });
    }
};
