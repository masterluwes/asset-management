<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TI2-183: the part of a room an asset is in (entrance, bedroom, bathroom, kitchen). Each asset type has a usual area;
 * what a room type holds and each asset can have their own. Empty means the usual area of the asset's type, so older
 * assets need no change.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'hams_room_class_items', 'assets'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('hams_area', 20)->nullable();
            });
        }

        // The same model may be in two areas of one room type, such as a television in the bedroom and in the kitchen.
        Schema::table('hams_room_class_items', function (Blueprint $table) {
            $table->unique(['room_class_id', 'model_id', 'hams_area'], 'hams_room_class_items_area_unique');
            $table->dropUnique(['room_class_id', 'model_id']);
        });
    }

    public function down(): void
    {
        // One row per model again: the first area's row stays.
        DB::table('hams_room_class_items')->whereNotIn('id', DB::table('hams_room_class_items')
            ->groupBy('room_class_id', 'model_id')->selectRaw('min(id) as id')->pluck('id'))->delete();
        Schema::table('hams_room_class_items', function (Blueprint $table) {
            $table->unique(['room_class_id', 'model_id']);
            $table->dropUnique('hams_room_class_items_area_unique');
        });
        foreach (['categories', 'hams_room_class_items', 'assets'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('hams_area');
            });
        }
    }
};
