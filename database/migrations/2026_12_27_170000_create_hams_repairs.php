<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per repair of an asset: reported (by staff outside an inspection, or when it is sent), sent, started, fixed,
 * and closed when the asset is back in use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hams_repairs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('asset_id');
            $table->string('problem', 500)->nullable();
            $table->string('photo')->nullable();
            $table->boolean('urgent')->default(false);
            $table->boolean('room_blocked')->default(false);
            $table->unsignedInteger('previous_status_id')->nullable();
            foreach (['reported', 'sent', 'started', 'fixed', 'closed'] as $step) {
                $table->timestamp($step.'_at')->nullable();
                $table->string($step.'_by_name')->nullable();
            }
            $table->string('fixed_note', 500)->nullable();
            $table->index(['company_id', 'closed_at']);
            $table->index('asset_id');
        });
        // Sending for repair needs a status that says so.
        $hasRepair = DB::table('status_labels')->whereNull('deleted_at')->where(['deployable' => 0, 'pending' => 0, 'archived' => 0])->exists();
        if (! $hasRepair && DB::table('companies')->whereNotNull('property_code')->exists()) {
            DB::table('status_labels')->insert(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hams_repairs');
    }
};
