<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Tests\TestCase;

class HamsRoleChangeTest extends TestCase
{
    private Company $property;

    protected function setUp(): void
    {
        parent::setUp();
        $this->property = Company::factory()->create(['property_code' => 'HBH', 'property_active' => 1, 'name' => 'Harbor House']);
    }

    private function member(string $group, ?Company $company = null, array $attributes = []): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create($attributes + ['last_login' => now(), 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    private function roleLog(User $user): ?Actionlog
    {
        return Actionlog::withoutGlobalScopes()->where('item_id', $user->id)->where('action_type', ActionType::RoleChanged->value)->first();
    }

    public function test_a_super_admin_moves_a_property_admin_down_to_staff_with_a_reason()
    {
        $superAdmin = $this->member('Super Admin');
        $ana = $this->member('Property Admin', $this->property, ['first_name' => 'Ana', 'last_name' => 'Reyes']);
        $this->member('Property Admin', $this->property);

        $this->actingAs($superAdmin)->post(route('hams.access.role', $ana), ['role' => 'staff', 'reason' => 'Moved to the front desk'])
            ->assertRedirect(route('hams.access.index'))
            ->assertSessionHas('success', trans('hams.role_changed', ['name' => 'Ana Reyes', 'role' => 'Staff']));

        $ana = $ana->fresh();
        $this->assertSame('staff', $ana->hamsRole());
        $this->assertSame(['Staff'], $ana->groups->pluck('name')->all());
        $this->assertSame('Moved to the front desk', $this->roleLog($ana)->note);
        $this->assertSame(['role' => ['old' => 'Property Admin', 'new' => 'Staff']], json_decode($this->roleLog($ana)->log_meta, true));

        // The change applies on Ana's next request: user management is gone.
        $this->actingAs($ana)->get(route('hams.users.index'))->assertForbidden();
    }

    public function test_the_last_active_property_admin_of_a_property_cannot_be_moved_down()
    {
        $ana = $this->member('Property Admin', $this->property, ['first_name' => 'Ana', 'last_name' => 'Reyes']);
        // A revoked Property Admin does not count: the property would still have nobody to manage it.
        $this->member('Property Admin', $this->property, ['activated' => 0]);

        $this->actingAs($this->member('Super Admin'))->post(route('hams.access.role', $ana), ['role' => 'staff', 'reason' => 'Moved'])
            ->assertSessionHas('error', trans('hams.last_property_admin', ['name' => 'Ana Reyes']));

        $this->assertSame('property', $ana->fresh()->hamsRole());
        $this->assertNull($this->roleLog($ana));
    }

    public function test_a_super_admin_moves_only_property_admins_down_and_never_to_the_same_role()
    {
        $maintenance = $this->member('Maintenance Personnel', $this->property, ['first_name' => 'Ben', 'last_name' => 'Cruz']);
        $staff = $this->member('Staff', $this->property, ['first_name' => 'Cai', 'last_name' => 'Lim']);
        $this->actingAs($this->member('Super Admin'));

        $this->post(route('hams.access.role', $maintenance), ['role' => 'staff', 'reason' => 'x'])
            ->assertSessionHas('error', trans('hams.only_property_admin_moves_down'));
        $this->post(route('hams.access.role', $staff), ['role' => 'staff', 'reason' => 'x'])
            ->assertSessionHas('error', trans('hams.already_has_role', ['name' => 'Cai Lim', 'role' => 'Staff']));

        $this->assertSame('maintenance', $maintenance->fresh()->hamsRole());
        $this->assertDatabaseMissing('action_logs', ['action_type' => ActionType::RoleChanged->value]);
    }

    public function test_a_property_admin_moves_staff_to_maintenance_and_back_with_a_reason()
    {
        $propertyAdmin = $this->member('Property Admin', $this->property);
        $mia = $this->member('Staff', $this->property, ['first_name' => 'Mia', 'last_name' => 'Cruz']);
        $this->actingAs($propertyAdmin);

        $this->post(route('hams.users.role', $mia), ['role' => 'maintenance', 'reason' => 'Joined the engineering team'])
            ->assertRedirect(route('hams.users.index'))
            ->assertSessionHas('success', trans('hams.role_changed', ['name' => 'Mia Cruz', 'role' => 'Maintenance Personnel']));
        $this->assertSame(['Maintenance Personnel'], $mia->fresh()->groups->pluck('name')->all());

        $this->post(route('hams.users.role', $mia), ['role' => 'staff', 'reason' => 'Back to housekeeping'])->assertSessionHas('success');
        $this->assertSame('staff', $mia->fresh()->hamsRole());
        $this->assertSame(2, Actionlog::where('item_id', $mia->id)->where('action_type', ActionType::RoleChanged->value)->count());
        $this->assertSame('property', $propertyAdmin->fresh()->hamsRole());
    }

    public function test_a_property_admin_cannot_change_a_role_without_a_reason_or_beyond_staff_and_maintenance()
    {
        $mia = $this->member('Staff', $this->property);
        $this->actingAs($this->member('Property Admin', $this->property));

        $this->post(route('hams.users.role', $mia), ['role' => 'maintenance', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('hams.users.role', $mia), ['role' => 'property', 'reason' => 'Promote'])->assertSessionHasErrors('role');
        $this->post(route('hams.users.role', $mia), ['role' => 'staff', 'reason' => 'x'])
            ->assertSessionHas('error', trans('hams.already_has_role', ['name' => $mia->full_name, 'role' => 'Staff']));

        $this->assertSame('staff', $mia->fresh()->hamsRole());
    }

    public function test_a_refused_role_change_keeps_the_typed_reason_and_shows_the_problem_next_to_it()
    {
        $mia = $this->member('Staff', $this->property);
        $tooLong = trim(str_repeat('Moved to the night shift ', 41));
        $message = trans('validation.max.string', ['attribute' => 'reason', 'max' => 1000]);

        $page = $this->actingAs($this->member('Property Admin', $this->property))->from(route('hams.users.index'))->followingRedirects()
            ->post(route('hams.users.role', $mia), ['for' => $mia->id, 'role' => 'maintenance', 'reason' => $tooLong])
            ->assertOk()
            ->assertSee('value="'.e($tooLong).'"', false)
            ->assertSee('<span class="error">'.e($message).'</span>', false)
            ->assertDontSee('<p class="notice error" role="alert">'.e($message).'</p>', false);

        // Only this person's form opens again.
        $this->assertSame(1, substr_count($page->getContent(), '<details class="role-change" name="action-'.$mia->id.'"  open >'));
        $this->assertSame('staff', $mia->fresh()->hamsRole());
    }

    public function test_a_property_admin_cannot_change_their_own_role_another_admin_or_another_propertys_people()
    {
        $propertyAdmin = $this->member('Property Admin', $this->property);
        $otherAdmin = $this->member('Property Admin', $this->property);
        $elsewhere = $this->member('Staff', Company::factory()->create(['property_code' => 'AEON', 'property_active' => 1]));
        $this->actingAs($propertyAdmin);

        foreach ([$propertyAdmin, $otherAdmin, $elsewhere] as $person) {
            $this->post(route('hams.users.role', $person), ['role' => 'maintenance', 'reason' => 'x'])->assertNotFound();
        }

        $this->assertSame('property', $propertyAdmin->fresh()->hamsRole());
        $this->assertSame('staff', $elsewhere->fresh()->hamsRole());
    }

    public function test_staff_and_maintenance_cannot_change_roles()
    {
        $mia = $this->member('Staff', $this->property);

        foreach (['Staff', 'Maintenance Personnel'] as $group) {
            $this->actingAs($this->member($group, $this->property))
                ->post(route('hams.users.role', $mia), ['role' => 'maintenance', 'reason' => 'x'])->assertForbidden();
        }

        $this->assertSame('staff', $mia->fresh()->hamsRole());
    }

    public function test_the_change_says_what_it_does_and_shows_in_history_with_the_old_and_new_role()
    {
        $propertyAdmin = $this->member('Property Admin', $this->property);
        $ana = $this->member('Property Admin', $this->property, ['first_name' => 'Ana', 'last_name' => 'Reyes']);
        $mia = $this->member('Staff', $this->property, ['first_name' => 'Mia', 'last_name' => 'Cruz']);
        $superAdmin = $this->member('Super Admin');

        $this->actingAs($superAdmin)->get(route('hams.access.index'))
            ->assertOk()
            ->assertSee(trans('hams.role_effects.property_to_staff', ['name' => 'Ana Reyes', 'property' => 'Harbor House']));
        $this->actingAs($propertyAdmin)->get(route('hams.users.index'))
            ->assertOk()
            ->assertSee(trans('hams.role_effects.staff_to_maintenance', ['name' => 'Mia Cruz']));

        $this->post(route('hams.users.role', $mia), ['role' => 'maintenance', 'reason' => 'Joined the engineering team']);
        $this->actingAs($superAdmin)->post(route('hams.access.role', $ana), ['role' => 'staff', 'reason' => 'Moved to the front desk']);

        $this->actingAs($propertyAdmin)->get(route('hams.history.index'))
            ->assertOk()
            ->assertSee(trans('general.role_changed'))
            ->assertSee('Joined the engineering team')
            ->assertSee('Moved to the front desk')
            ->assertSee('Maintenance Personnel');
    }
}
