<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TI2-68: property isolation is switched on and system-wide alert emails are off.
 */
class ConfigureHamsPropertyIsolationSettingsTest extends TestCase
{
    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_15_024949_configure_hams_property_isolation_settings.php');
        $migration->up();
    }

    public function test_turns_on_property_isolation_and_turns_off_global_alert_emails(): void
    {
        DB::table('settings')->update([
            'full_multiple_companies_support' => 0,
            'scope_locations_fmcs' => 0,
            'null_company_is_floater' => 1,
            'alerts_enabled' => 1,
            'alert_email' => 'alerts@example.com',
        ]);

        $this->runMigration();

        $settings = DB::table('settings')->first();
        $this->assertEquals(1, $settings->full_multiple_companies_support);
        $this->assertEquals(1, $settings->scope_locations_fmcs);
        $this->assertEquals(0, $settings->null_company_is_floater);
        $this->assertEquals(0, $settings->alerts_enabled);
        $this->assertSame('', $settings->alert_email);
    }

    public function test_does_nothing_before_setup_has_created_the_settings_row(): void
    {
        DB::table('settings')->delete();

        $this->runMigration();

        $this->assertSame(0, DB::table('settings')->count());
    }
}
