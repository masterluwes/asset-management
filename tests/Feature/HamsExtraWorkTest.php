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
        $this->assertSame(['profile', 'locations', 'roomAssets', 'inspections', 'activity'], $this->menuLinks($ben));
        $this->actingAs($ben)->get(route('hams.inspections.index'))->assertOk();
        $this->actingAs($ben)->get(route('hams.history.index'))->assertOk();

        // Taking the extra away leaves the main role and its access as they were.
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $ben), [])->assertSessionHas('success');
        $ben = $ben->fresh();
        $this->assertSame('maintenance', $ben->hamsRole());
        $this->assertNull($ben->hamsExtraWork());
        $this->assertSame(['old' => 'Room inspections', 'new' => 'No extra work'], $this->lastLog($ben)['extra_work']);
        $this->assertSame(['profile', 'locations'], $this->menuLinks($ben));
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
        $this->assertSame(['profile', 'locations', 'roomAssets', 'inspections', 'activity'], $this->menuLinks($mia));
    }

    public function test_a_role_change_ends_the_extra_work_of_the_old_role()
    {
        $mia = $this->member('Staff', ['first_name' => 'Mia', 'last_name' => 'Cruz']);
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $mia), ['extra_work' => '1']);

        $this->post(route('hams.users.role', $mia), ['role' => 'maintenance', 'reason' => 'Joined the engineering team'])->assertSessionHas('success');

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
