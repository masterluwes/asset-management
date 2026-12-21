<?php

namespace Tests\Feature\Authentication;

use App\Models\Asset;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HamsSignInTest extends TestCase
{
    public static function roles(): array
    {
        return [
            'super admin' => ['Super Admin', 'system'],
            'property admin' => ['Property Admin', 'property'],
            'staff' => ['Staff', 'staff'],
            'maintenance personnel' => ['Maintenance Personnel', 'maintenance'],
        ];
    }

    private function hamsUser(string $group): User
    {
        $user = User::factory()->create(['username' => 'person@hams.test', 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}']));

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

    public function test_login_page_keeps_remember_me_and_autocomplete_setting()
    {
        User::factory()->create();
        config(['auth.login_autocomplete' => false]);

        $this->get(route('login'))
            ->assertSee('name="remember"', false)
            ->assertSee('autocomplete="off"', false)
            ->assertDontSee('autocomplete="on"', false);
    }

    public function test_login_page_shows_login_note_google_and_saml_when_configured()
    {
        User::factory()->create();
        $this->settings->set([
            'login_note' => 'Use your hotel email',
            'google_login' => '1',
            'google_client_id' => 'hams.apps.googleusercontent.com',
            'google_client_secret' => 'client-secret',
            'saml_enabled' => '1',
        ]);

        $this->get(route('login'))
            ->assertSee('Use your hotel email')
            ->assertSee(route('google.redirect'), false)
            ->assertSee(route('saml.login'), false);
    }

    public function test_login_page_hides_google_and_saml_when_not_configured()
    {
        User::factory()->create();

        $this->get(route('login'))
            ->assertDontSee(route('google.redirect'), false)
            ->assertDontSee(route('saml.login'), false);
    }

    public function test_dev_preview_link_only_shows_in_local_environment()
    {
        User::factory()->create();

        $this->get(route('login'))->assertDontSee('hams/index.html', false);

        $this->app['env'] = 'local';
        $this->get(route('login'))->assertSee('hams/index.html', false);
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

    public function test_break_glass_superuser_lands_on_the_snipe_it_admin_pages_not_a_hams_workspace()
    {
        User::factory()->superuser()->create(['username' => 'breakglass@hams.test']);

        $this->post('/login', ['username' => 'breakglass@hams.test', 'password' => 'password'])
            ->assertRedirect(route('home'));

        $this->get(route('hams.workspace'))->assertForbidden();
    }

    public function test_super_admin_cannot_open_hotel_data_in_snipe_it_pages()
    {
        $superAdmin = $this->hamsUser('Super Admin');
        $this->post('/login', ['username' => 'person@hams.test', 'password' => 'password']);

        $staff = User::factory()->create();
        $asset = Asset::factory()->create();

        $this->get(route('hardware.index'))->assertForbidden();
        $this->get(route('hardware.show', $asset))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('users.show', $staff))->assertForbidden();
        $this->actingAsForApi($superAdmin)->getJson('/api/v1/hardware')->assertForbidden();
        $this->getJson(route('api.users.show', $staff))->assertForbidden();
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

    public function test_password_typed_by_an_admin_does_not_sign_in()
    {
        $this->actingAs(User::factory()->createUsers()->viewUsers()->create())
            ->post(route('users.store'), [
                'first_name' => 'New',
                'last_name' => 'Staff',
                'username' => 'new.staff@hams.test',
                'email' => 'new.staff@hams.test',
                'password' => 'Plain-Text-Pass-123!',
                'password_confirmation' => 'Plain-Text-Pass-123!',
                'activated' => '1',
            ])
            ->assertSessionHasNoErrors();

        auth()->logout();
        $this->post('/login', ['username' => 'new.staff@hams.test', 'password' => 'Plain-Text-Pass-123!']);
        $this->assertGuest();
    }

    public function test_password_set_by_the_user_is_stored_hashed_and_signs_in()
    {
        $user = User::factory()->create(['username' => 'new.staff@hams.test', 'email' => 'new.staff@hams.test']);
        $token = Password::broker('invites')->createToken($user);

        $this->post(url('/password/reset'), [
            'token' => $token,
            'username' => 'new.staff@hams.test',
            'password' => 'Plain-Text-Pass-123!',
            'password_confirmation' => 'Plain-Text-Pass-123!',
        ]);
        auth()->logout();

        $stored = $user->fresh()->password;
        $this->assertStringStartsWith('$2y$', $stored);
        $this->assertTrue(Hash::check('Plain-Text-Pass-123!', $stored));

        $this->post('/login', ['username' => 'new.staff@hams.test', 'password' => 'Plain-Text-Pass-123!']);
        $this->assertAuthenticated();
    }

    public function test_signing_out_ends_the_session()
    {
        $this->hamsUser('Staff');

        $this->post('/login', ['username' => 'person@hams.test', 'password' => 'password'])
            ->assertRedirect(route('hams.workspace'));
        $this->assertAuthenticated();

        $this->post(route('logout.post'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get(route('hams.workspace'))->assertRedirect(route('login'));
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

    public function test_forgot_password_page_uses_hams_design()
    {
        User::factory()->create();

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('hams/workspace.css')
            ->assertSee('action="'.url('/password/email').'"', false)
            ->assertSee('name="username"', false)
            ->assertSee(trans('general.hams_back_to_sign_in'));
    }

    public function test_forgot_password_page_links_to_custom_reset_url_when_set()
    {
        $this->settings->set(['custom_forgot_pass_url' => 'https://reset.example.com']);

        User::factory()->create();

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('https://reset.example.com')
            ->assertDontSee('name="username"', false);
    }

    public function test_sign_in_and_choose_password_pages_offer_the_show_password_button()
    {
        $token = Password::broker('invites')->createToken(User::factory()->create(['email' => 'mia@harborhouse.test']));

        foreach ([route('login'), route('password.reset', ['token' => $token, 'email' => 'mia@harborhouse.test'])] as $page) {
            $html = $this->get($page)->assertOk()->assertSee('type="password"', false)->getContent();
            $this->assertSame(1, substr_count($html, 'hams/forms.js'), $page);
            $this->assertStringContainsString('data-show-password="Show password"', $html);
            $this->assertStringContainsString('data-hide-password="Hide password"', $html);
        }
    }

    public function test_invite_link_shows_the_set_password_form_with_the_email_filled_in()
    {
        $user = User::factory()->create(['email' => 'mia@harborhouse.test']);
        $token = Password::broker('invites')->createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => 'mia@harborhouse.test']))
            ->assertOk()
            ->assertSee('hams/workspace.css')
            ->assertSee('name="token" value="'.$token.'"', false)
            ->assertSee(trans('hams.choose_password'))
            ->assertSee('value="mia@harborhouse.test"', false)
            ->assertSee('name="password_confirmation"', false);
    }

    public function test_set_password_link_with_the_email_sent_as_a_list_does_not_crash()
    {
        User::factory()->create(['email' => 'mia@harborhouse.test']);

        $this->get(url('/password/reset/abc123').'?email[]=mia@harborhouse.test&username[]=mia')
            ->assertOk()
            ->assertSee(trans('hams.link_used'));
    }

    public function test_used_or_unknown_link_says_so_instead_of_showing_the_form()
    {
        $user = User::factory()->create(['email' => 'mia@harborhouse.test']);
        $token = Password::broker('invites')->createToken($user);
        Password::broker('invites')->deleteToken($user);

        foreach (['mia@harborhouse.test', 'nobody@harborhouse.test'] as $email) {
            $this->get(route('password.reset', ['token' => $token, 'email' => $email]))
                ->assertOk()
                ->assertSee(trans('hams.link_used'))
                ->assertDontSee('name="password"', false);
        }
    }

    public function test_two_factor_pages_use_hams_design()
    {
        $this->settings->set(['two_factor_enabled' => '2']);
        $user = User::factory()->create(['two_factor_secret' => '', 'two_factor_enrolled' => 0]);

        $this->actingAs($user)->get(route('two-factor-enroll'))
            ->assertOk()
            ->assertSee('hams/workspace.css')
            ->assertSee('name="two_factor_secret"', false);

        $user->forceFill(['two_factor_enrolled' => 1])->save();

        $this->actingAs($user->fresh())->get(route('two-factor'))
            ->assertOk()
            ->assertSee('hams/workspace.css')
            ->assertSee('name="two_factor_secret"', false)
            ->assertSee('action="'.route('logout.post').'"', false);
    }

    private function userWithOwnUsername(): User
    {
        return User::factory()->create([
            'username' => 'wesman',
            'email' => 'wes@example.org',
            'password' => Hash::make('Plain-Text-Pass-123!'),
        ]);
    }

    public function test_user_can_sign_in_with_email_when_username_differs()
    {
        $this->userWithOwnUsername();

        $this->post('/login', ['username' => 'wes@example.org', 'password' => 'Plain-Text-Pass-123!']);

        $this->assertAuthenticated();
    }

    public function test_user_can_set_password_with_email_when_username_differs()
    {
        $user = $this->userWithOwnUsername();
        $token = Password::broker('invites')->createToken($user);

        $this->post(url('/password/reset'), [
            'token' => $token,
            'username' => 'wes@example.org',
            'password' => 'Brand-New-Pass-456!',
            'password_confirmation' => 'Brand-New-Pass-456!',
        ]);

        $this->assertTrue(Hash::check('Brand-New-Pass-456!', $user->fresh()->password));
    }

    public function test_forgot_password_accepts_email_when_username_differs()
    {
        $this->userWithOwnUsername();

        $this->post(route('password.email'), ['username' => 'wes@example.org']);

        $this->assertDatabaseHas('password_resets', ['email' => 'wes@example.org']);
    }

    public function test_email_shared_by_two_accounts_does_not_sign_in()
    {
        $this->userWithOwnUsername();
        // Accounts made before emails had to be unique can still share one.
        User::factory()->make(['username' => 'other', 'email' => 'wes@example.org', 'password' => Hash::make('Plain-Text-Pass-123!')])->saveQuietly();
        $this->assertSame(2, User::where('email', 'wes@example.org')->count());

        $this->post('/login', ['username' => 'wes@example.org', 'password' => 'Plain-Text-Pass-123!']);

        $this->assertGuest();
    }
}
