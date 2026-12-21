<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TI2-180: departments of a property get a short code (ENG, HK) and can be deactivated, each asset can belong to
 * one, and each asset type (category) gets a short code (AC, TV) for the asset tags of TI2-182.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('hams_code', 4)->nullable()->after('name');
            $table->boolean('hams_active')->default(true)->after('hams_code');
            // A code names one department per property; other properties may use the same code.
            $table->unique(['company_id', 'hams_code'], 'departments_hams_code_unique');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedInteger('hams_department_id')->nullable()->index();
        });

        Schema::table('categories', function (Blueprint $table) {
            // Categories are shared by every property, so a code names one category across all of them.
            $table->string('hams_code', 4)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['hams_code']);
            $table->dropColumn('hams_code');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex(['hams_department_id']);
            $table->dropColumn('hams_department_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique('departments_hams_code_unique');
            $table->dropColumn(['hams_code', 'hams_active']);
        });
    }
};
