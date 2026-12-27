<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A photo of what is wrong: kept on the open checklist (asset id => file) until it is submitted, then on the result. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hams_room_checklists', function (Blueprint $table) {
            $table->text('photos')->nullable();
        });
        Schema::table('hams_inspection_results', function (Blueprint $table) {
            $table->string('photo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hams_room_checklists', function (Blueprint $table) {
            $table->dropColumn('photos');
        });
        Schema::table('hams_inspection_results', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
};
