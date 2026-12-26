<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which floors each person inspects ("My rounds"), and when a user last read the dashboard's recent activity. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hams_floor_staff', function (Blueprint $table) {
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('floor_id');
            $table->unsignedInteger('user_id');
            $table->primary(['floor_id', 'user_id']);
            $table->index(['company_id', 'user_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('hams_activity_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hams_floor_staff');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('hams_activity_seen_at');
        });
    }
};
