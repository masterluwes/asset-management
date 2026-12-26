<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When an asset's HAMS label was last printed, so the Print labels page can say which ones are still to do. */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->timestamp('hams_label_printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('hams_label_printed_at');
        });
    }
};
