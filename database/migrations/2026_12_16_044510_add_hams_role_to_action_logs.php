<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HAMS history (FR-10): the HAMS role the person had when they did it, so a later role change never rewrites
 * old entries. Filled in for HAMS account entries; Snipe-IT's own entries leave it empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('action_logs', function (Blueprint $table) {
            $table->string('hams_role', 40)->nullable()->after('created_by');
        });
    }

    public function down(): void
    {
        Schema::table('action_logs', function (Blueprint $table) {
            $table->dropColumn('hams_role');
        });
    }
};
