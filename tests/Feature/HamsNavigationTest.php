<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Tests\TestCase;

/**
 * Signed in, the workspace menu shows only built pages (TI2-19).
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

    public function test_the_sample_data_preview_is_not_served_outside_a_local_install()
    {
        $this->get('/hams/index.html')->assertRedirect()->assertDontSee('sample-inventory.js');
        $this->actingAs($this->member('Staff'))->get('/hams/index.html')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('hams/index.html'));
    }

    public function test_each_role_is_offered_only_the_pages_that_are_built()
    {
        $property = Company::factory()->create(['property_code' => 'HBH']);

        $this->assertSame(['calendar', 'profile', 'locations', 'departments', 'assets', 'inspections', 'users', 'reports', 'activity'], $this->menuLinks($this->member('Property Admin', $property)));
        $this->assertSame(['calendar', 'profile', 'locations', 'roomAssets', 'inspections', 'activity'], $this->menuLinks($this->member('Staff', $property)));
        $this->assertSame(['calendar', 'profile', 'locations', 'activity'], $this->menuLinks($this->member('Maintenance Personnel', $property)));
        $this->assertSame(['profile', 'properties', 'provisioning', 'admins', 'assetTypes', 'audit'], $this->menuLinks($this->member('Super Admin')));
    }

    public function test_every_role_can_find_a_page_from_a_server_rendered_page()
    {
        $property = Company::factory()->create(['property_code' => 'HBH']);

        foreach (['Property Admin', 'Staff', 'Maintenance Personnel', 'Super Admin'] as $role) {
            $this->actingAs($this->member($role, $role === 'Super Admin' ? null : $property))->get(route('hams.account.show'))->assertOk()
                ->assertSee(['class="search-trigger" aria-keyshortcuts="Control+K"', '<dialog id="dialog"'], false)->assertSee($role === 'Super Admin' ? 'Find a page' : 'Find a room or asset');
        }
    }
}
