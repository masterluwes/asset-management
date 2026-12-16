<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Database\Seeders\HamsRoleSeeder;
use Tests\TestCase;

/**
 * Signed in, the workspace menu shows only built pages (TI2-19); the demo property opens the real pages.
 */
class HamsNavigationTest extends TestCase
{
    private function member(string $group, ?Company $company = null): User
    {
        $user = ($company ? User::factory()->forCompany($company) : User::factory()->withoutCompany())->create(['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    /**
     * The menu items the server gives the signed-in user, in menu order.
     *
     * @return list<string>
     */
    private function menuLinks(User $user): array
    {
        $html = $this->actingAs($user)->get(route('hams.workspace'))->assertOk()->getContent();
        $this->assertSame(1, preg_match("/window\.hamsSession = JSON\.parse\('(.*?)'\);/s", $html, $session));

        return array_keys(json_decode(json_decode('"'.$session[1].'"'), true)['links']);
    }

    public function test_each_role_is_offered_only_the_pages_that_are_built()
    {
        $property = Company::factory()->create(['property_code' => 'HBH']);

        $this->assertSame(['profile', 'locations', 'assets', 'inspections', 'users', 'activity'], $this->menuLinks($this->member('Property Admin', $property)));
        $this->assertSame(['profile', 'locations', 'roomAssets', 'inspections', 'activity'], $this->menuLinks($this->member('Staff', $property)));
        $this->assertSame(['profile', 'locations'], $this->menuLinks($this->member('Maintenance Personnel', $property)));
        $this->assertSame(['profile', 'properties', 'provisioning', 'admins', 'audit'], $this->menuLinks($this->member('Super Admin')));
    }

    public function test_the_seeder_makes_harbor_house_an_active_property_whose_real_pages_open()
    {
        $this->seed(HamsRoleSeeder::class);

        $this->assertDatabaseHas('companies', ['name' => 'Harbor House', 'property_code' => 'HBH', 'property_active' => 1]);
        $admin = User::where('username', 'propertyadmin@hams.test')->firstOrFail();
        foreach (['hams.assets.index', 'hams.locations.index', 'hams.inspections.index'] as $page) {
            $this->actingAs($admin)->get(route($page))->assertOk();
        }
    }

    public function test_the_seeder_keeps_an_existing_property_code_and_switches_the_property_on()
    {
        Company::factory()->create(['name' => 'Harbor House', 'property_code' => 'HHB-01', 'property_active' => false]);

        $this->seed(HamsRoleSeeder::class);
        $this->seed(HamsRoleSeeder::class);

        $this->assertDatabaseHas('companies', ['name' => 'Harbor House', 'property_code' => 'HHB-01', 'property_active' => 1]);
        $this->assertSame(1, Company::where('name', 'Harbor House')->count());
    }
}
