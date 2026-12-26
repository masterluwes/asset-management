<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsEmailChangedNotification;
use App\Notifications\HamsPasswordChangedNotification;
use App\Notifications\HamsVerifyNewEmailNotification;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HamsAccountTest extends TestCase
{
    private const PASSWORD = 'Current-pass-2026!';

    private int $property;

    protected function setUp(): void
    {
        parent::setUp();
        $this->property = DB::table('companies')->insertGetId(['name' => 'Harbor Hotel', 'property_code' => 'HBR-01', 'created_at' => now()]);
    }

    private function member(string $role = 'Staff', array $attributes = []): User
    {
        $user = User::factory()->withoutCompany()->create($attributes + ['permissions' => '{}', 'first_name' => 'Ana', 'last_name' => 'Cruz',
            'email' => 'ana@hams.test', 'username' => 'ana@hams.test', 'mobile' => null, 'password' => Hash::make(self::PASSWORD)]);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        if ($role !== 'Super Admin') {
            $user->companies()->attach($this->property);
        }
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    public function test_every_shell_form_gets_the_form_basics_and_a_failed_save_keeps_what_was_typed(): void
    {
        $this->member();

        $this->from('/my-profile')->patch('/my-profile', ['first_name' => '', 'last_name' => 'Typed-Last', 'mobile' => '0917 555 0101'])
            ->assertRedirect('/my-profile');
        $this->get('/my-profile')->assertOk()
            ->assertSee('hams/forms.js', false)->assertSee('hams/forms.css', false)
            ->assertSee('data-required-note="* required"', false)->assertSee('data-show-password="Show password"', false)
            ->assertSee('data-many-problems=":count fields need attention', false)
            ->assertSee('data-saving="Saving…"', false)->assertSee('data-offline="No internet connection, so this was not sent.', false)
            ->assertSee('Leave without saving?')->assertSee('data-offline="No internet connection. You can read this page', false)
            // Pages that don't mark their fields still get the count and focus from these.
            ->assertSee('data-error-fields="first_name"', false)->assertSee('data-old-fields="first_name last_name mobile"', false)
            ->assertSee('name="first_name"', false)->assertSee('aria-invalid="true"', false)
            ->assertSee('value="Typed-Last"', false)->assertSee('value="0917 555 0101"', false);
    }

    public function test_page_renders()
    {
        foreach (['Property Admin' => 'admin', 'Staff' => 'staff', 'Maintenance Personnel' => 'fixer'] as $group => $login) {
            $this->member($group, ['email' => "$login@hams.test", 'username' => "$login@hams.test", 'mobile' => '0917 555 0101']);
            $this->get('/my-profile')->assertOk()->assertSee('My profile')->assertSee("$login@hams.test")->assertSee($group)
                ->assertSee('Harbor Hotel')->assertSee('0917 555 0101')->assertDontSee('Website');
        }
        $this->member('Super Admin', ['email' => 'root@hams.test', 'username' => 'root@hams.test']);
        $this->get('/my-profile')->assertOk()->assertSee('All properties');
        $this->get('/workspace')->assertSee('my-profile');
    }

    public function test_requires_permission()
    {
        $admin = User::factory()->superuser()->create();
        $this->get('/my-profile')->assertRedirect('/login');
        $this->actingAs($admin);
        $this->get('/my-profile')->assertForbidden();
        $this->get('/account/profile')->assertOk();
        // The break-glass superuser's profile link leads to Snipe-IT's own profile page.
        $this->get('/')->assertOk()->assertSee(route('profile'))->assertDontSee('my-profile');
    }

    public function test_snipe_it_profile_password_and_api_pages_lead_to_my_profile()
    {
        $this->member('Property Admin', ['permissions' => '{"self.api":"1"}']);
        foreach (['/account/profile', '/account/password', '/account/api'] as $page) {
            $this->get($page)->assertRedirect('/my-profile');
        }
        $this->post('/account/profile', ['first_name' => 'X'])->assertForbidden();
        $this->post('/account/password', ['current_password' => self::PASSWORD, 'password' => 'Another-pass-1!', 'password_confirmation' => 'Another-pass-1!'])
            ->assertForbidden();
        // No personal API keys for property roles, even with the self.api permission.
        $this->post('/oauth/personal-access-tokens', ['name' => 'mine'])->assertForbidden();
        $this->actingAs(auth()->user(), 'api')->postJson('/api/v1/account/personal-access-tokens', ['name' => 'mine'])->assertForbidden();
        $this->assertSame(0, DB::table('oauth_access_tokens')->count());
    }

    public function test_only_name_and_mobile_can_be_changed_and_changes_are_recorded()
    {
        $user = $this->member('Staff');
        $this->patch('/my-profile', ['first_name' => ' Anna ', 'last_name' => 'Reyes', 'mobile' => '+63 917 555 0199',
            'email' => 'hacker@hams.test', 'username' => 'root', 'permissions' => '{"superuser":"1"}', 'groups' => [1],
            'company_id' => 999, 'activated' => 0, 'role' => 'Property Admin'])
            ->assertRedirect('/my-profile')->assertSessionHas('success', 'Your details were saved.');

        $user->refresh();
        $this->assertSame(['Anna', 'Reyes', '+63 917 555 0199', 'ana@hams.test', 'ana@hams.test', '{}', 1],
            [$user->first_name, $user->last_name, $user->mobile, $user->email, $user->username, $user->permissions, (int) $user->activated]);
        $this->assertSame('staff', $user->hamsRole());
        $this->assertSame([$this->property], $user->companies()->pluck('companies.id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['first_name' => ['old' => 'Ana', 'new' => 'Anna'], 'last_name' => ['old' => 'Cruz', 'new' => 'Reyes'],
            'mobile' => ['old' => null, 'new' => '+63 917 555 0199']],
            json_decode(DB::table('action_logs')->where('action_type', 'profile updated')->where('item_id', $user->id)->value('log_meta'), true));
        $this->assertSame($user->id, (int) DB::table('action_logs')->where('action_type', 'profile updated')->value('created_by'));

        $this->patch('/my-profile', ['first_name' => '', 'mobile' => '<script>'])->assertSessionHasErrors(['first_name', 'mobile']);
        $this->patch('/my-profile', ['first_name' => 'Anna', 'last_name' => 'Reyes', 'mobile' => '+63 917 555 0199'])
            ->assertSessionHas('success', 'Nothing was changed.');
        $this->assertSame(1, DB::table('action_logs')->where('action_type', 'profile updated')->count());
    }

    public function test_password_change_signs_out_other_devices_revokes_keys_and_sends_a_notice()
    {
        Notification::fake();
        $user = $this->member('Property Admin');
        $oldRemember = $user->getRememberToken();
        DB::table('sessions')->insert([
            ['id' => 'other-phone', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()],
            ['id' => 'someone-else', 'user_id' => $user->id + 1000, 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ]);
        DB::table('oauth_access_tokens')->insert(['id' => 'token-1', 'user_id' => $user->id, 'client_id' => 1, 'name' => 'old key',
            'scopes' => '[]', 'revoked' => false, 'created_at' => now(), 'updated_at' => now()]);
        $new = ['password' => 'Brand-new-pass-77!', 'password_confirmation' => 'Brand-new-pass-77!'];

        $this->post('/my-profile/password', ['current_password' => self::PASSWORD, 'password' => 'Brand-new-pass-77!', 'password_confirmation' => 'different'])
            ->assertSessionHasErrors('password');
        $this->post('/my-profile/password', ['current_password' => self::PASSWORD, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertSessionHasErrors('password');
        $this->post('/my-profile/password', ['current_password' => self::PASSWORD] + $new)
            ->assertRedirect('/my-profile')->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('Brand-new-pass-77!', $user->password));
        $this->assertNotSame($oldRemember, $user->getRememberToken());
        $this->assertDatabaseMissing('sessions', ['id' => 'other-phone']);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-else']);
        $this->assertDatabaseHas('oauth_access_tokens', ['id' => 'token-1', 'revoked' => true]);
        $this->assertDatabaseHas('action_logs', ['action_type' => 'password changed', 'item_id' => $user->id, 'created_by' => $user->id]);
        Notification::assertSentTo($user, HamsPasswordChangedNotification::class,
            fn ($notification) => $notification->toMail()->subject === 'Your password was changed');
    }

    public function test_a_common_password_is_refused_in_plain_words_even_with_the_setting_off()
    {
        $this->settings->set(['pwd_secure_uncommon' => 0]);
        $user = $this->member('Staff');

        $this->post('/my-profile/password', ['current_password' => self::PASSWORD, 'password' => 'Password123', 'password_confirmation' => 'Password123'])
            ->assertRedirect()->assertSessionHasErrors(['password' => trans('validation.dumbpwd')]);
        $page = $this->from('/my-profile')->followingRedirects()
            ->post('/my-profile/password', ['current_password' => self::PASSWORD, 'password' => 'Password123', 'password_confirmation' => 'Password123'])->getContent();
        $this->assertSame(1, substr_count($page, 'one of the most common ones'));
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_a_password_sent_as_a_list_is_refused_with_the_complexity_rules_on()
    {
        $this->settings->set(['pwd_secure_uncommon' => 1, 'pwd_secure_complexity' => 'letters|numbers|case_diff|symbols']);
        $user = $this->member('Staff');

        $this->post('/my-profile/password', ['current_password' => self::PASSWORD, 'password' => ['Brand-new-pass-77!'], 'password_confirmation' => ['Brand-new-pass-77!']])
            ->assertRedirect()->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_the_password_stays_changed_when_the_notice_cannot_be_sent()
    {
        Event::listen(MessageSending::class, fn () => throw new \RuntimeException('Mail server down'));
        $user = $this->member('Staff');

        $this->post('/my-profile/password', ['current_password' => self::PASSWORD, 'password' => 'Brand-new-pass-77!', 'password_confirmation' => 'Brand-new-pass-77!'])
            ->assertRedirect('/my-profile')->assertSessionHas('success');
        $this->assertTrue(Hash::check('Brand-new-pass-77!', $user->fresh()->password));
    }

    public function test_a_wrong_current_password_uses_the_sign_in_lockout()
    {
        $user = $this->member('Staff');
        foreach (range(1, (int) config('auth.login_throttle.max_attempts')) as $try) {
            $this->post('/my-profile/password', ['current_password' => 'wrong', 'password' => 'Brand-new-pass-77!', 'password_confirmation' => 'Brand-new-pass-77!'])
                ->assertSessionHasErrors('current_password');
        }
        // Locked out: even the right password is refused here, by the email form, and on the sign-in form.
        $this->post('/my-profile/password', ['current_password' => self::PASSWORD, 'password' => 'Brand-new-pass-77!', 'password_confirmation' => 'Brand-new-pass-77!'])
            ->assertSessionHasErrors(['current_password' => 'Too many login attempts. Please try again in 1 minute(s).']);
        $this->post('/my-profile/email', ['email' => 'new@hams.test', 'email_password' => self::PASSWORD])->assertSessionHasErrors('email_password');
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));

        Auth::logout();
        $this->post('/login', ['username' => 'ana@hams.test', 'password' => self::PASSWORD]);
        $this->assertGuest();
    }

    public function test_email_changes_only_after_the_link_is_opened()
    {
        Notification::fake();
        $user = $this->member('Staff');
        User::factory()->create(['email' => 'taken@hams.test', 'username' => 'taken-user']);
        User::factory()->create(['email' => 'x@other.test', 'username' => 'login@hams.test']);

        $this->post('/my-profile/email', ['email' => 'new@hams.test', 'email_password' => 'wrong'])->assertSessionHasErrors('email_password');
        foreach (['TAKEN@hams.test', 'login@hams.test'] as $taken) {
            $this->post('/my-profile/email', ['email' => $taken, 'email_password' => self::PASSWORD])
                ->assertSessionHasErrors(['email' => 'This email cannot be used. Choose another address.']);
        }
        $this->post('/my-profile/email', ['email' => 'not-an-email', 'email_password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->post('/my-profile/email', ['email' => ' New@Hams.test ', 'email_password' => self::PASSWORD])
            ->assertSessionHas('success', 'We sent a link to new@hams.test. Open it to finish the change.');
        $this->assertSame('ana@hams.test', $user->fresh()->email);

        $link = null;
        Notification::assertSentOnDemand(HamsVerifyNewEmailNotification::class, function ($notification, $channels, AnonymousNotifiable $notifiable) use (&$link) {
            $link = $notification->link;

            return $notifiable->routes['mail'] === 'new@hams.test';
        });
        $path = parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY);

        // A tampered link, or the link opened by another account, changes nothing.
        $this->get(str_replace('user='.$user->id, 'user='.($user->id + 1), $path))->assertForbidden();
        $other = User::factory()->withoutCompany()->create();
        $other->groups()->attach(Group::where('name', 'Staff')->first());
        $other->companies()->attach($this->property);
        $this->flushSession();
        $this->actingAs($other)->get($path)->assertForbidden();
        $this->flushSession();

        $this->actingAs($user)->get($path)->assertRedirect('/my-profile')->assertSessionHas('success', 'Your email was changed.');
        $user->refresh();
        $this->assertSame(['new@hams.test', 'new@hams.test'], [$user->email, $user->username]);
        Notification::assertSentOnDemand(HamsEmailChangedNotification::class,
            fn ($notification, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'ana@hams.test'
                && $notification->newEmail === 'new@hams.test');
        $this->assertDatabaseHas('action_logs', ['action_type' => 'email changed', 'item_id' => $user->id]);

        // The same link cannot be used again once the email has changed.
        $this->get($path)->assertForbidden();
    }

    public function test_only_links_actually_sent_count_toward_the_hourly_limit()
    {
        Notification::fake();
        $this->member('Staff');
        foreach (range(1, 8) as $try) {
            $this->post('/my-profile/email', ['email' => "typo$try", 'email_password' => self::PASSWORD])->assertSessionHasErrors('email');
        }
        foreach (range(1, 6) as $try) {
            $this->post('/my-profile/email', ['email' => "new$try@hams.test", 'email_password' => self::PASSWORD])->assertSessionHas('success');
        }
        $this->post('/my-profile/email', ['email' => 'new7@hams.test', 'email_password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Too many links were sent. Try again in 60 minute(s).']);
        Notification::assertSentOnDemandTimes(HamsVerifyNewEmailNotification::class, 6);
    }

    public function test_my_devices_lists_and_signs_out_sessions()
    {
        config(['session.driver' => 'database']);
        $user = $this->member('Maintenance Personnel');
        $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/120.0 Mobile/15E148 Safari/604.1';
        DB::table('sessions')->insert([
            ['id' => 'phone-session', 'user_id' => $user->id, 'user_agent' => $phone, 'ip_address' => '10.0.0.5', 'payload' => '', 'last_activity' => now()->subMinutes(5)->getTimestamp()],
            ['id' => 'laptop-session', 'user_id' => $user->id, 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/121.0', 'ip_address' => '10.0.0.6', 'payload' => '', 'last_activity' => now()->subMinutes(10)->getTimestamp()],
            ['id' => 'expired-session', 'user_id' => $user->id, 'user_agent' => 'Old', 'ip_address' => null, 'payload' => '', 'last_activity' => now()->subHours(2)->getTimestamp()],
            ['id' => 'not-mine', 'user_id' => $user->id + 1000, 'user_agent' => 'Other', 'ip_address' => null, 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ]);

        $html = $this->get('/my-profile')->assertOk()->assertSee('Chrome &middot; iPhone', false)->assertSee('Firefox &middot; Windows', false)
            ->assertDontSee('phone-session')->assertDontSee('Old')->assertSee('Sign out all other devices')->getContent();
        $phoneKey = hash_hmac('sha256', 'phone-session', config('app.key'));
        $this->assertStringContainsString($phoneKey, $html);

        $this->delete('/my-profile/devices/'.hash_hmac('sha256', 'not-mine', config('app.key')))->assertNotFound();
        $this->delete('/my-profile/devices/'.$phoneKey)->assertRedirect('/my-profile')->assertSessionHas('success', 'The device was signed out.');
        $this->assertDatabaseMissing('sessions', ['id' => 'phone-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'laptop-session']);
        $this->assertDatabaseHas('action_logs', ['action_type' => 'device signed out', 'item_id' => $user->id]);

        $this->delete('/my-profile/devices')->assertSessionHas('success', 'All other devices were signed out.');
        $this->assertSame(['not-mine'], DB::table('sessions')->where('id', '!=', session()->getId())->pluck('id')->all());
    }

    public function test_sessions_idle_out_after_thirty_minutes_and_remembered_sign_in_lasts_thirty_days()
    {
        $this->assertLessThanOrEqual(30, config('session.lifetime'));
        $this->assertSame(43200, config('auth.guards.web.remember'));
    }
}
