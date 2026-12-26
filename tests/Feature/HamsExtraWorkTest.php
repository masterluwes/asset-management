<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Tests\TestCase;

/**
 * Extra work (TI2-178): a Property Admin gives Staff or Maintenance Personnel the other role's work
 * on top of their main role, and takes it away again, without changing the main role.
 */
class HamsExtraWorkTest extends TestCase
{
    private Company $property;

    private User $propertyAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->property = Company::factory()->create(['property_code' => 'HBH']);
        $this->propertyAdmin = $this->member('Property Admin');
    }

    private function member(string $group, array $attributes = []): User
    {
        $user = User::factory()->forCompany($this->property)->create($attributes + ['permissions' => '{}', 'last_login' => now()]);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    /**
     * @return list<string>
     */
    private function menuLinks(User $user): array
    {
        $html = $this->actingAs($user)->get(route('hams.workspace'))->assertOk()->getContent();
        $this->assertSame(1, preg_match("/window\.hamsSession = JSON\.parse\('(.*?)'\);/s", $html, $session));

        return array_keys(json_decode(json_decode('"'.$session[1].'"'), true)['links']);
    }

    private function lastLog(User $user): array
    {
        return json_decode(Actionlog::withoutGlobalScopes()->where('item_id', $user->id)
            ->where('action_type', ActionType::PermissionsChanged->value)->latest('id')->value('log_meta'), true);
    }

    public function test_maintenance_personnel_given_room_inspections_get_staff_access_and_keep_their_main_role()
    {
        $ben = $this->member('Maintenance Personnel', ['first_name' => 'Ben', 'last_name' => 'Reyes']);
        $this->actingAs($ben)->get(route('hams.inspections.index'))->assertForbidden();

        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $ben), ['extra_work' => '1'])
            ->assertRedirect(route('hams.users.index'))->assertSessionHas('success');

        $ben = $ben->fresh();
        $this->assertSame('maintenance', $ben->hamsRole());
        $this->assertSame('staff', $ben->hamsExtraWork());
        $this->assertSame(['old' => 'No extra work', 'new' => 'Room inspections'], $this->lastLog($ben)['extra_work']);
        $this->actingAs($this->propertyAdmin)->get(route('hams.users.index'))->assertSee('Maintenance Personnel + Room inspections');
        $this->assertSame(['calendar', 'profile', 'locations', 'roomAssets', 'inspections', 'activity'], $this->menuLinks($ben));
        $this->actingAs($ben)->get(route('hams.inspections.index'))->assertOk();
        $this->actingAs($ben)->get(route('hams.history.index'))->assertOk();

        // Taking the extra away leaves the main role and its access as they were.
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $ben), ['extra_work' => '0', 'extra_work_was' => '1'])->assertSessionHas('success');
        $ben = $ben->fresh();
        $this->assertSame('maintenance', $ben->hamsRole());
        $this->assertNull($ben->hamsExtraWork());
        $this->assertSame(['old' => 'Room inspections', 'new' => 'No extra work'], $this->lastLog($ben)['extra_work']);
        $this->assertSame(['calendar', 'profile', 'locations', 'activity'], $this->menuLinks($ben));
        $this->actingAs($ben)->get(route('hams.inspections.index'))->assertForbidden();
    }

    public function test_staff_given_engineering_work_show_both_and_keep_their_staff_access()
    {
        $mia = $this->member('Staff', ['first_name' => 'Mia', 'last_name' => 'Cruz']);

        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $mia), ['extra_work' => '1'])->assertSessionHas('success');

        $mia = $mia->fresh();
        $this->assertSame('staff', $mia->hamsRole());
        $this->assertTrue($mia->hasHamsAccess(['maintenance']));
        $this->actingAs($this->propertyAdmin)->get(route('hams.users.index'))->assertSee('Staff + Engineering work');
        $this->assertSame(['calendar', 'profile', 'locations', 'roomAssets', 'inspections', 'activity'], $this->menuLinks($mia));
    }

    public function test_saving_permissions_from_an_old_open_tab_keeps_the_extra_work()
    {
        $mia = $this->member('Staff');
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $mia), ['extra_work' => '1', 'extra_work_was' => '0']);

        // A page from before the field existed sends nothing about extra work.
        $this->post(route('hams.users.permissions', $mia), ['permissions' => ['verify_repairs']])->assertSessionHas('success');
        $this->assertSame('maintenance', $mia->fresh()->hamsExtraWork());

        // A page opened before the extra was given sends the box as it was then: empty and not touched.
        $this->post(route('hams.users.permissions', $mia), ['permissions' => ['export_records'], 'extra_work' => '0', 'extra_work_was' => '0'])->assertSessionHas('success');
        $this->assertSame('maintenance', $mia->fresh()->hamsExtraWork());
        $this->assertArrayNotHasKey('extra_work', $this->lastLog($mia));

        // The other way around: a page from before it was taken away does not give it back.
        $this->post(route('hams.users.permissions', $mia), ['extra_work' => '0', 'extra_work_was' => '1']);
        $this->post(route('hams.users.permissions', $mia), ['extra_work' => '1', 'extra_work_was' => '1']);
        $this->assertNull($mia->fresh()->hamsExtraWork());
    }

    public function test_the_profile_page_shows_the_extra_work_with_the_main_role()
    {
        $ben = $this->member('Maintenance Personnel');
        $this->actingAs($ben)->get(route('hams.account.show'))->assertOk()->assertSee('Maintenance Personnel')->assertDontSee('Maintenance Personnel + ');

        $ben->groups()->attach(Group::firstOrCreate(['name' => User::HAMS_EXTRA_WORK['staff']], ['permissions' => '{}'])->id);

        $this->actingAs($ben->fresh())->get(route('hams.account.show'))->assertOk()->assertSee('Maintenance Personnel + Room inspections');
    }

    public function test_a_super_admin_is_told_that_a_role_change_ends_the_extra_work()
    {
        $mia = $this->member('Staff', ['first_name' => 'Mia', 'last_name' => 'Cruz']);
        $mia->groups()->attach(Group::firstOrCreate(['name' => User::HAMS_EXTRA_WORK['maintenance']], ['permissions' => '{}'])->id);
        $superAdmin = User::factory()->create(['permissions' => '{}', 'last_login' => now()]);
        $superAdmin->groups()->attach(Group::firstOrCreate(['name' => 'Super Admin'], ['permissions' => '{}'])->id);

        $this->actingAs($superAdmin->fresh())->get(route('hams.access.index'))->assertSee('Their extra work (Engineering work) ends too.');
        $this->post(route('hams.access.role', $mia), ['role' => 'property', 'reason' => 'Promoted'])
            ->assertSessionHas('success', 'Mia Cruz is now Property Admin. Their extra work (Engineering work) ends too.');
        $this->assertNull($mia->fresh()->hamsExtraWork());
    }

    public function test_a_role_change_ends_the_extra_work_of_the_old_role()
    {
        $mia = $this->member('Staff', ['first_name' => 'Mia', 'last_name' => 'Cruz']);
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $mia), ['extra_work' => '1']);

        $this->get(route('hams.users.index'))->assertSee('Their extra work (Engineering work) ends too.');
        $this->post(route('hams.users.role', $mia), ['role' => 'maintenance', 'reason' => 'Joined the engineering team'])
            ->assertSessionHas('success', 'Mia Cruz is now Maintenance Personnel. Their extra work (Engineering work) ends too.');

        $this->assertSame(['Maintenance Personnel'], $mia->fresh()->groups->pluck('name')->all());
        $this->assertSame(['old' => 'Engineering work', 'new' => 'No extra work'], json_decode(Actionlog::withoutGlobalScopes()
            ->where('item_id', $mia->id)->where('action_type', ActionType::RoleChanged->value)->value('log_meta'), true)['extra_work']);
    }

    public function test_only_staff_and_maintenance_get_access_from_extra_work_and_only_a_property_admin_gives_it()
    {
        $mia = $this->member('Staff');
        $ben = $this->member('Maintenance Personnel');
        $this->actingAs($mia)->post(route('hams.users.permissions', $ben), ['extra_work' => '1'])->assertForbidden();
        $this->actingAs($ben)->post(route('hams.users.permissions', $mia), ['extra_work' => '1'])->assertForbidden();
        $this->assertNull($ben->fresh()->hamsExtraWork());
        $this->assertNull($mia->fresh()->hamsExtraWork());

        // An extra work group on anyone else, or on its own, gives nothing.
        $noRole = User::factory()->forCompany($this->property)->create(['permissions' => '{}']);
        $noRole->groups()->attach(Group::firstOrCreate(['name' => User::HAMS_EXTRA_WORK['staff']], ['permissions' => '{}'])->id);
        $this->assertFalse($noRole->fresh()->hasHamsAccess(['staff']));
        $this->actingAs($noRole->fresh())->get(route('hams.inspections.index'))->assertForbidden();
    }
}
