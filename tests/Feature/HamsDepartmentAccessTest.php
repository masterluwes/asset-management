<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HamsDepartmentAccessTest extends TestCase
{
    private Company $property;

    private int $housekeeping;

    private int $frontOffice;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->property = Company::factory()->create(['property_code' => 'HBH', 'property_active' => 1, 'name' => 'Harbor House']);
        $this->housekeeping = $this->department($this->property, 'Housekeeping', 'HK');
        $this->frontOffice = $this->department($this->property, 'Front Office', 'FO');
    }

    private function department(Company $property, string $name, string $code): int
    {
        return DB::table('departments')->insertGetId(['name' => $name, 'hams_code' => $code, 'hams_active' => true, 'company_id' => $property->id, 'created_at' => now()]);
    }

    private function member(string $group, ?Company $company = null, array $attributes = []): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create($attributes + ['last_login' => now(), 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    private function departmentOf(string $email): ?int
    {
        $id = User::withoutGlobalScopes()->where('email', $email)->value('department_id');

        return $id ? (int) $id : null;
    }

    public function test_a_property_admin_with_a_department_sees_and_manages_only_its_people()
    {
        $admin = $this->member('Property Admin', $this->property, ['department_id' => $this->housekeeping]);
        $ana = $this->member('Staff', $this->property, ['first_name' => 'Ana', 'last_name' => 'Reyes', 'department_id' => $this->housekeeping]);
        $ben = $this->member('Maintenance Personnel', $this->property, ['first_name' => 'Ben', 'last_name' => 'Cruz', 'department_id' => $this->frontOffice]);
        $cai = $this->member('Staff', $this->property, ['first_name' => 'Cai', 'last_name' => 'Lim']);

        $this->actingAs($admin)->get(route('hams.users.index'))
            ->assertOk()
            ->assertSee(trans('hams.team_people', ['team' => 'Housekeeping', 'count' => 1]))
            ->assertSee('Ana Reyes')
            ->assertDontSee('Ben Cruz')
            ->assertDontSee('Cai Lim')
            ->assertDontSee(route('hams.users.department', $ana));

        // Other departments and people without one are out of reach, like another property's people.
        foreach ([$ben, $cai] as $other) {
            $this->post(route('hams.users.revoke', $other), ['reason' => 'x'])->assertNotFound();
            $this->post(route('hams.users.role', $other), ['role' => 'staff', 'reason' => 'x'])->assertNotFound();
            $this->assertSame(1, (int) $other->fresh()->activated);
        }
        $this->post(route('hams.users.department', $ana), ['department_id' => $this->frontOffice])->assertForbidden();
        $this->assertSame($this->housekeeping, (int) $ana->fresh()->department_id);

        $this->post(route('hams.users.revoke', $ana), ['reason' => 'Left the hotel'])->assertRedirect(route('hams.users.index'));
        $this->assertSame(0, (int) $ana->fresh()->activated);
    }

    public function test_a_property_admin_with_a_department_invites_only_into_it()
    {
        $admin = $this->member('Property Admin', $this->property, ['department_id' => $this->housekeeping]);

        $this->actingAs($admin)->get(route('hams.users.index'))
            ->assertSee(trans('hams.joins_department', ['department' => 'Housekeeping']))
            ->assertDontSee('people[0][department_id]', false);

        $this->post(route('hams.users.store'), ['people' => [['first_name' => 'Dina', 'email' => 'dina@harborhouse.test', 'role' => 'staff', 'department_id' => $this->frontOffice]]])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->housekeeping, $this->departmentOf('dina@harborhouse.test'));
    }

    public function test_a_whole_property_admin_sees_everyone_and_moves_people_between_departments()
    {
        $admin = $this->member('Property Admin', $this->property);
        $this->member('Staff', $this->property, ['department_id' => $this->housekeeping]);
        $this->member('Staff', $this->property, ['department_id' => $this->frontOffice]);
        $cai = $this->member('Staff', $this->property, ['first_name' => 'Cai', 'last_name' => 'Lim']);
        $elsewhere = $this->department(Company::factory()->create(['property_code' => 'SKY', 'property_active' => 1]), 'Housekeeping', 'HK');

        $this->actingAs($admin)->get(route('hams.users.index'))
            ->assertOk()
            ->assertSee(trans('hams.team_people', ['team' => 'Harbor House', 'count' => 3]));

        $this->post(route('hams.users.department', $cai), ['department_id' => $elsewhere])->assertSessionHasErrors('department_id');
        $this->assertNull($cai->fresh()->department_id);

        $this->post(route('hams.users.department', $cai), ['department_id' => $this->housekeeping])
            ->assertSessionHas('success', trans('hams.department_moved', ['name' => 'Cai Lim', 'department' => 'Housekeeping']));
        $this->assertSame($this->housekeeping, (int) $cai->fresh()->department_id);

        $log = Actionlog::withoutGlobalScopes()->where('item_id', $cai->id)->where('action_type', ActionType::DepartmentChanged->value)->first();
        $this->assertSame(['department' => ['old' => 'No department', 'new' => 'Housekeeping']], json_decode($log->log_meta, true));
        $this->get(route('hams.history.index'))->assertOk()->assertSee(trans('general.department_changed'));
    }

    public function test_a_whole_property_admin_invites_into_a_department_of_their_property_only()
    {
        $admin = $this->member('Property Admin', $this->property);
        $elsewhere = $this->department(Company::factory()->create(['property_code' => 'SKY', 'property_active' => 1]), 'Housekeeping', 'HK');

        $this->actingAs($admin)->post(route('hams.users.store'), ['people' => [
            ['first_name' => 'Eva', 'email' => 'eva@harborhouse.test', 'role' => 'staff', 'department_id' => $this->frontOffice],
            ['first_name' => 'Fe', 'email' => 'fe@harborhouse.test', 'role' => 'staff', 'department_id' => $elsewhere],
        ]])->assertSessionHasErrors('people.1.department_id');

        $this->assertSame($this->frontOffice, $this->departmentOf('eva@harborhouse.test'));
        $this->assertNull(User::withoutGlobalScopes()->where('email', 'fe@harborhouse.test')->first());
    }

    public function test_a_super_admin_gives_a_property_admin_a_department_which_then_limits_whom_they_manage()
    {
        $superAdmin = $this->member('Super Admin');
        $admin = $this->member('Property Admin', $this->property, ['first_name' => 'Gia', 'last_name' => 'Tan']);
        $this->member('Staff', $this->property, ['first_name' => 'Ana', 'last_name' => 'Reyes', 'department_id' => $this->frontOffice]);
        $elsewhere = $this->department(Company::factory()->create(['property_code' => 'SKY', 'property_active' => 1]), 'Housekeeping', 'HK');

        $this->actingAs($superAdmin)->post(route('hams.access.store'), ['people' => [
            ['first_name' => 'Hal', 'email' => 'hal@harborhouse.test', 'company_id' => $this->property->id, 'department_id' => $this->housekeeping],
            ['first_name' => 'Ivy', 'email' => 'ivy@harborhouse.test', 'company_id' => $this->property->id, 'department_id' => $elsewhere],
        ]])->assertSessionHasErrors('people.1.department_id');
        $this->assertSame($this->housekeeping, $this->departmentOf('hal@harborhouse.test'));

        $this->post(route('hams.access.department', $superAdmin), ['department_id' => null])
            ->assertSessionHas('error', trans('hams.department_needs_property'));
        $this->post(route('hams.access.department', $admin), ['department_id' => $elsewhere])->assertSessionHasErrors('department_id');
        $this->post(route('hams.access.department', $admin), ['department_id' => $this->housekeeping])
            ->assertSessionHas('success', trans('hams.department_moved', ['name' => 'Gia Tan', 'department' => 'Housekeeping']));

        $this->actingAs($admin->fresh())->get(route('hams.users.index'))
            ->assertSee(trans('hams.team_people', ['team' => 'Housekeeping', 'count' => 0]))
            ->assertDontSee('Ana Reyes');
    }

    public function test_a_property_admin_whose_department_was_removed_reaches_nobody()
    {
        $admin = $this->member('Property Admin', $this->property, ['first_name' => 'Gia', 'last_name' => 'Tan', 'department_id' => $this->housekeeping]);
        $ana = $this->member('Staff', $this->property, ['first_name' => 'Ana', 'last_name' => 'Reyes', 'department_id' => $this->housekeeping]);
        $this->member('Staff', $this->property, ['first_name' => 'Ben', 'last_name' => 'Cruz']);
        DB::table('departments')->where('id', $this->housekeeping)->update(['deleted_at' => now()]);

        // Not the whole property: nobody, until a Super Admin gives them a department again.
        $this->actingAs($admin)->get(route('hams.users.index'))
            ->assertOk()
            ->assertSee(trans('hams.department_removed'))
            ->assertDontSee('Ana Reyes')
            ->assertDontSee('Ben Cruz')
            ->assertDontSee(route('hams.users.store'));
        $this->post(route('hams.users.revoke', $ana), ['reason' => 'x'])->assertNotFound();
        $this->post(route('hams.users.store'), ['people' => [['first_name' => 'Dina', 'email' => 'dina@harborhouse.test', 'role' => 'staff']]])
            ->assertSessionHas('error', trans('hams.department_removed'));
        $this->assertNull(User::withoutGlobalScopes()->where('email', 'dina@harborhouse.test')->first());

        // The Super Admin sees it and is told what clearing the department does.
        $this->actingAs($this->member('Super Admin'))->get(route('hams.access.index'))
            ->assertSee(trans('hams.removed_department'))
            ->assertSee(trans('hams.clear_department_hint'));
    }

    public function test_a_property_without_departments_shows_no_department_choices()
    {
        DB::table('departments')->delete();
        $ana = $this->member('Staff', $this->property);

        $this->actingAs($this->member('Property Admin', $this->property))->get(route('hams.users.index'))
            ->assertOk()
            ->assertDontSee('people[0][department_id]', false)
            ->assertDontSee(route('hams.users.department', $ana));
    }

    public function test_staff_and_maintenance_cannot_change_departments()
    {
        $ana = $this->member('Staff', $this->property);

        foreach (['Staff', 'Maintenance Personnel'] as $group) {
            $this->actingAs($this->member($group, $this->property));
            $this->post(route('hams.users.department', $ana), ['department_id' => $this->housekeeping])->assertForbidden();
            $this->post(route('hams.access.department', $ana), ['department_id' => $this->housekeeping])->assertForbidden();
        }
        $this->assertNull($ana->fresh()->department_id);
    }
}
