<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** For a correction: when the inspection it corrects was first submitted, since its results are about that moment. */
    public function up(): void
    {
        Schema::table('hams_inspections', function (Blueprint $table) {
            $table->timestamp('first_submitted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hams_inspections', function (Blueprint $table) {
            $table->dropColumn('first_submitted_at');
        });
    }
};
