<?php

namespace Tests\Feature\Authentication;

use App\Models\Group;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HamsSignInTest extends TestCase
{
    public static function roles(): array
    {
        return [
            'property admin' => ['Property Admin', 'property'],
            'staff' => ['Staff', 'staff'],
            'maintenance personnel' => ['Maintenance Personnel', 'maintenance'],
        ];
    }

    private function hamsUser(string $group): User
    {
        $user = User::factory()->create(['username' => 'person@hams.test', 'permissions' => '{}']);
        $user->groups()->attach(Group::factory()->create(['name' => $group, 'permissions' => '{}']));

        return $user->fresh();
    }

    public function test_login_page_uses_hams_design()
    {
        User::factory()->create(); // otherwise /login redirects to /setup

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Access your property workspace.')
            ->assertSee('hams/workspace.css')
            ->assertSee('name="username"', false);
    }

    #[DataProvider('roles')]
    public function test_group_member_signs_in_and_lands_on_their_role_workspace(string $group, string $role)
    {
        $this->hamsUser($group);

        $this->post('/login', ['username' => 'person@hams.test', 'password' => 'password'])
            ->assertRedirect(route('hams.workspace'));

        $this->get(route('hams.workspace'))
            ->assertOk()
            ->assertViewHas('role', $role);
    }

    public function test_superuser_lands_on_super_admin_workspace()
    {
        User::factory()->superuser()->create(['username' => 'boss@hams.test']);

        $this->post('/login', ['username' => 'boss@hams.test', 'password' => 'password'])
            ->assertRedirect(route('hams.workspace'));

        $this->get(route('hams.workspace'))->assertViewHas('role', 'system');
    }

    public function test_wrong_password_stays_on_login_with_error()
    {
        $this->hamsUser('Staff');

        $this->from(route('login'))
            ->post('/login', ['username' => 'person@hams.test', 'password' => 'wrong'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_deactivated_user_cannot_sign_in()
    {
        $this->hamsUser('Staff')->update(['activated' => 0]);

        $this->post('/login', ['username' => 'person@hams.test', 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_workspace_requires_sign_in()
    {
        User::factory()->create();

        $this->get(route('hams.workspace'))->assertRedirect(route('login'));
    }

    public function test_user_without_hams_role_cannot_open_workspace()
    {
        $this->actingAs(User::factory()->create(['permissions' => '{}']))
            ->get(route('hams.workspace'))
            ->assertForbidden();
    }

    public function test_signed_in_hams_user_visiting_login_goes_to_workspace()
    {
        $this->actingAs($this->hamsUser('Staff'))
            ->get(route('login'))
            ->assertRedirect(route('hams.workspace'));
    }
}
