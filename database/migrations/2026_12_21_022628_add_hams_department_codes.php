<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TI2-180: departments of a property get a short code (ENG, HK) and each asset can belong to one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('hams_code', 10)->nullable()->after('name');
            // A code names one department per property; other properties may use the same code.
            $table->unique(['company_id', 'hams_code'], 'departments_hams_code_unique');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedInteger('hams_department_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex(['hams_department_id']);
            $table->dropColumn('hams_department_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique('departments_hams_code_unique');
            $table->dropColumn('hams_code');
        });
    }
};
