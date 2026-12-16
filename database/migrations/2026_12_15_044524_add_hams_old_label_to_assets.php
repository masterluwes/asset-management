<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The label an asset carried before HAMS re-tagged it, so staff can still find it by the old sticker.
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('hams_old_label', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('hams_old_label');
        });
    }
};
