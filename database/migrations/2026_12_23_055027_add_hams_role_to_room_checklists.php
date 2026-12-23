<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** TI2-33: the role the person had when they opened a room checklist, so History shows it. Older checklists keep NULL. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hams_room_checklists', function (Blueprint $table) {
            $table->string('opened_by_role', 20)->nullable()->after('opened_by_name');
        });
    }

    public function down(): void
    {
        Schema::table('hams_room_checklists', function (Blueprint $table) {
            $table->dropColumn('opened_by_role');
        });
    }
};
