<?php

namespace Tests\Feature\Users;

use App\Models\User;
use Tests\TestCase;

/**
 * HAMS rules for accounts made outside the User access screen.
 */
class HamsUserRulesTest extends TestCase
{
    public function test_user_form_refuses_an_email_another_account_has()
    {
        User::factory()->create(['email' => 'taken@hams.test']);

        $this->actingAs(User::factory()->createUsers()->create())
            ->post(route('users.store'), ['first_name' => 'Eve', 'username' => 'eve', 'email' => 'taken@hams.test'])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['username' => 'eve']);
    }

    public function test_api_refuses_an_email_another_account_has()
    {
        User::factory()->create(['email' => 'taken@hams.test']);

        $this->actingAsForApi(User::factory()->createUsers()->create())
            ->postJson(route('api.users.store'), ['first_name' => 'Eve', 'username' => 'eve', 'email' => 'taken@hams.test'])
            ->assertStatusMessageIs('error')
            ->assertJsonPath('messages.email.0', fn ($message) => $message !== null);

        $this->assertDatabaseMissing('users', ['username' => 'eve']);
    }

    public function test_api_says_a_password_is_not_accepted()
    {
        $admin = User::factory()->createUsers()->editUsers()->create();
        $user = User::factory()->create();
        $originalPassword = $user->password;

        $this->actingAsForApi($admin)
            ->postJson(route('api.users.store'), ['first_name' => 'Eve', 'username' => 'eve', 'password' => 'Typed-By-Admin-123!'])
            ->assertStatusMessageIs('error')
            ->assertJsonPath('messages.password.0', trans('admin/users/general.password_set_by_user'));

        $this->actingAsForApi($admin)
            ->patchJson(route('api.users.update', $user), ['first_name' => 'New', 'password' => 'Typed-By-Admin-123!'])
            ->assertStatusMessageIs('error')
            ->assertJsonPath('messages.password.0', trans('admin/users/general.password_set_by_user'));

        $this->assertDatabaseMissing('users', ['username' => 'eve']);
        $this->assertSame($originalPassword, $user->fresh()->password);
        $this->assertNotSame('New', $user->fresh()->first_name);
    }

    public function test_user_can_keep_their_own_email_when_edited()
    {
        $user = User::factory()->create(['email' => 'mine@hams.test']);

        $this->actingAs(User::factory()->editUsers()->create())
            ->put(route('users.update', $user), ['first_name' => 'New', 'username' => $user->username, 'email' => 'mine@hams.test'])
            ->assertSessionHasNoErrors();

        $this->assertSame('New', $user->fresh()->first_name);
    }
}
