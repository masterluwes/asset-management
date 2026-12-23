<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsInviteNotification;
use App\Rules\RealEmail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HamsInviteEmailTest extends TestCase
{
    private Company $property;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->property = Company::factory()->create(['property_code' => 'HBH', 'property_active' => 1]);
    }

    private function member(string $group, ?Company $company = null): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create(['last_login' => now(), 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    /**
     * Posts the same email to all three invite forms; each must refuse it with this message next to the email.
     * Each form is checked right after its own post, since the session only holds the last request's errors.
     */
    private function assertEveryFormRefuses(string $email, string $message): void
    {
        $superAdmin = $this->member('Super Admin');
        $propertyAdmin = $this->member('Property Admin', $this->property);

        $this->actingAs($superAdmin)->post(route('hams.access.store'), [
            'first_name' => 'Ana', 'email' => $email, 'company_id' => $this->property->id,
        ])->assertSessionHasErrors(['people.0.email' => $message]);
        $this->actingAs($superAdmin)->post(route('hams.properties.invite', $this->property->id), [
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $email,
        ])->assertSessionHasErrors(['email' => $message]);
        $this->actingAs($propertyAdmin)->post(route('hams.users.store'), [
            'first_name' => 'Ana', 'email' => $email, 'role' => 'staff',
        ])->assertSessionHasErrors(['people.0.email' => $message]);
    }

    /** Pretends only gmail.com takes mail and the DNS lookup of dns-down.test fails, so no test needs the internet. */
    private function fakeMailServers(): void
    {
        config(['hams.check_email_domains' => true]);
        $this->app->instance(RealEmail::class, new class extends RealEmail
        {
            protected function receivesMail(string $domain): ?bool
            {
                return $domain === 'dns-down.test' ? null : $domain === 'gmail.com';
            }
        });
    }

    public function test_every_invite_form_refuses_a_throwaway_email()
    {
        foreach (['ana@mailinator.com', 'ana@Inbox.YOPmail.com'] as $email) {
            $domain = strtolower(substr($email, strpos($email, '@') + 1));
            $this->assertEveryFormRefuses($email, trans('hams.email_disposable', ['domain' => $domain]));
            $this->assertDatabaseMissing('users', ['email' => strtolower($email)]);
        }
        Notification::assertNothingSent();
    }

    public function test_every_invite_form_refuses_a_domain_that_takes_no_mail()
    {
        $this->fakeMailServers();

        $this->assertEveryFormRefuses('ana@gmial.com', trans('hams.email_no_mail_server', ['domain' => 'gmial.com']));
        $this->assertDatabaseMissing('users', ['email' => 'ana@gmial.com']);
    }

    public function test_a_failed_dns_lookup_asks_to_try_again_instead_of_calling_the_email_wrong()
    {
        $this->fakeMailServers();

        $this->assertEveryFormRefuses('ana@dns-down.test', trans('hams.email_check_failed', ['domain' => 'dns-down.test']));
        $this->assertDatabaseMissing('users', ['email' => 'ana@dns-down.test']);
    }

    public function test_an_email_whose_domain_takes_mail_is_invited()
    {
        $this->fakeMailServers();

        $this->actingAs($this->member('Property Admin', $this->property))
            ->post(route('hams.users.store'), ['first_name' => 'Ana', 'email' => 'ana@gmail.com', 'role' => 'staff'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo(User::withoutGlobalScopes()->where('email', 'ana@gmail.com')->firstOrFail(), HamsInviteNotification::class);
    }

    public function test_an_invited_person_cannot_sign_in_until_they_set_a_password_from_the_link()
    {
        $this->actingAs($this->member('Super Admin'))->post(route('hams.access.store'), [
            'first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'company_id' => $this->property->id,
        ])->assertSessionHasNoErrors();
        $invited = User::withoutGlobalScopes()->where('email', 'ana@harborhouse.test')->firstOrFail();
        $token = null;
        Notification::assertSentTo($invited, HamsInviteNotification::class, function (HamsInviteNotification $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        auth()->logout();

        foreach (['', '*** NO PASSWORD ***', 'password'] as $guess) {
            $this->post('/login', ['username' => 'ana@harborhouse.test', 'password' => $guess]);
            $this->assertGuest();
        }

        // A common password is refused when the invite is accepted too.
        $this->post(url('/password/reset'), ['token' => $token, 'username' => 'ana@harborhouse.test', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertSessionHasErrors(['password' => trans('validation.dumbpwd')]);

        $this->post(url('/password/reset'), [
            'token' => $token, 'username' => 'ana@harborhouse.test',
            'password' => 'Harbor-House-2026!', 'password_confirmation' => 'Harbor-House-2026!',
        ]);
        auth()->logout();

        $this->post('/login', ['username' => 'ana@harborhouse.test', 'password' => 'Harbor-House-2026!']);
        $this->assertAuthenticatedAs($invited);
    }
}
