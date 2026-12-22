<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TI2-181: suppliers typed on the asset form belong to one property, so other properties never see them.
 * Suppliers without a property (Snipe-IT's own) are left as they are.
 * Not company_id: Snipe-IT treats any table with that column as company-owned and would then refuse its shared
 * suppliers to users of a company (Company::isCurrentUserHasAccess).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedInteger('hams_company_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropIndex(['hams_company_id']);
            $table->dropColumn('hams_company_id');
        });
    }
};
