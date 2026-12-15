<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TI2-68: HAMS property isolation (TI2-22).
 *
 * A property is a Snipe-IT company. Turns on full multiple company support, scopes
 * locations (floors and rooms) by property, stops users without a property from
 * seeing every property, and turns off the system-wide alert emails that list
 * items from several properties.
 */
return new class extends Migration
{
    public function up(): void
    {
        // shortcut: only updates an existing settings row; a fresh install gets it once setup has run and `php artisan migrate` is run again.
        DB::table('settings')->update([
            'full_multiple_companies_support' => 1,
            'scope_locations_fmcs' => 1,
            'null_company_is_floater' => 0,
            'alerts_enabled' => 0,
            // The expected-checkin and upcoming-audit reports only check alert_email, not alerts_enabled.
            'alert_email' => '',
        ]);
    }

    public function down(): void
    {
        // The old alert_email can't be restored because up() cleared it without keeping a copy.
        DB::table('settings')->update([
            'full_multiple_companies_support' => 0,
            'scope_locations_fmcs' => 0,
            'alerts_enabled' => 1,
        ]);
    }
};
