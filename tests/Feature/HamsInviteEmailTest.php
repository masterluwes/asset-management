<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use App\Notifications\WelcomeNotification;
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
     * Posts the same email to all three invite forms.
     *
     * @return array<string, \Illuminate\Testing\TestResponse>
     */
    private function inviteEverywhere(string $email): array
    {
        $superAdmin = $this->member('Super Admin');
        $propertyAdmin = $this->member('Property Admin', $this->property);

        return [
            'user access' => $this->actingAs($superAdmin)->post(route('hams.access.store'), [
                'first_name' => 'Ana', 'email' => $email, 'company_id' => $this->property->id,
            ]),
            'property page' => $this->actingAs($superAdmin)->post(route('hams.properties.invite', $this->property->id), [
                'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $email,
            ]),
            'property users' => $this->actingAs($propertyAdmin)->post(route('hams.users.store'), [
                'first_name' => 'Ana', 'email' => $email, 'role' => 'staff',
            ]),
        ];
    }

    /** Pretends only gmail.com takes mail, so no test needs the internet. */
    private function fakeMailServers(): void
    {
        config(['hams.check_email_domains' => true]);
        $this->app->instance(RealEmail::class, new class extends RealEmail
        {
            protected function receivesMail(string $domain): bool
            {
                return $domain === 'gmail.com';
            }
        });
    }

    public function test_every_invite_form_refuses_a_throwaway_email()
    {
        foreach (['ana@mailinator.com', 'ana@Inbox.YOPmail.com'] as $email) {
            foreach ($this->inviteEverywhere($email) as $response) {
                $domain = strtolower(substr($email, strpos($email, '@') + 1));
                $response->assertSessionHasErrors(['email' => trans('hams.email_disposable', ['domain' => $domain])]);
            }
            $this->assertDatabaseMissing('users', ['email' => strtolower($email)]);
        }
        Notification::assertNothingSent();
    }

    public function test_every_invite_form_refuses_a_domain_that_takes_no_mail()
    {
        $this->fakeMailServers();

        foreach ($this->inviteEverywhere('ana@gmial.com') as $response) {
            $response->assertSessionHasErrors(['email' => trans('hams.email_no_mail_server', ['domain' => 'gmial.com'])]);
        }
        $this->assertDatabaseMissing('users', ['email' => 'ana@gmial.com']);
    }

    public function test_an_email_whose_domain_takes_mail_is_invited()
    {
        $this->fakeMailServers();

        $this->actingAs($this->member('Property Admin', $this->property))
            ->post(route('hams.users.store'), ['first_name' => 'Ana', 'email' => 'ana@gmail.com', 'role' => 'staff'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo(User::withoutGlobalScopes()->where('email', 'ana@gmail.com')->firstOrFail(), WelcomeNotification::class);
    }

    public function test_an_invited_person_cannot_sign_in_until_they_set_a_password_from_the_link()
    {
        $this->actingAs($this->member('Super Admin'))->post(route('hams.access.store'), [
            'first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'company_id' => $this->property->id,
        ])->assertSessionHasNoErrors();
        $invited = User::withoutGlobalScopes()->where('email', 'ana@harborhouse.test')->firstOrFail();
        $token = null;
        Notification::assertSentTo($invited, WelcomeNotification::class, function (WelcomeNotification $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        auth()->logout();

        foreach (['', '*** NO PASSWORD ***', 'password'] as $guess) {
            $this->post('/login', ['username' => 'ana@harborhouse.test', 'password' => $guess]);
            $this->assertGuest();
        }

        $this->post(url('/password/reset'), [
            'token' => $token, 'username' => 'ana@harborhouse.test',
            'password' => 'Harbor-House-2026!', 'password_confirmation' => 'Harbor-House-2026!',
        ]);
        auth()->logout();

        $this->post('/login', ['username' => 'ana@harborhouse.test', 'password' => 'Harbor-House-2026!']);
        $this->assertAuthenticatedAs($invited);
    }
}
