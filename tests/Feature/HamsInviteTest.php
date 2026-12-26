<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsInviteNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class HamsInviteTest extends TestCase
{
    private function member(string $group, ?Company $company = null): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create(['last_login' => now(), 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    private function property(): Company
    {
        return Company::factory()->create(['name' => "O'Keefe & Sons Hotel", 'property_code' => 'HBH', 'property_active' => 1]);
    }

    /** Sends mail to a closed port, so every invite email fails. */
    private function breakTheMailServer(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        app('mail.manager')->purge('smtp');
    }

    public function test_a_super_admin_without_a_property_can_send_and_resend_an_invite_email()
    {
        $this->settings->enableMultipleFullCompanySupport();
        config(['mail.default' => 'array']);
        $superAdmin = $this->member('Super Admin');

        $this->actingAs($superAdmin)->post(route('hams.access.store'), [
            'first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'company_id' => $this->property()->id,
        ])->assertRedirect(route('hams.access.index'))->assertSessionHas('success');
        $invited = User::withoutGlobalScopes()->where('email', 'ana@harborhouse.test')->firstOrFail();
        $this->post(route('hams.access.resend', $invited->id))->assertSessionHas('success');

        $this->assertCount(2, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_a_failed_invite_email_leaves_no_account_behind_even_with_a_real_queue()
    {
        // A queued email would fail after the account was saved; the invite is sent at once instead.
        Queue::fake();
        $this->breakTheMailServer();

        $this->actingAs($this->member('Property Admin', $this->property()))->post(route('hams.users.store'), [
            'first_name' => 'Mia', 'email' => 'mia@harborhouse.test', 'role' => 'staff',
        ])->assertSessionHasErrors(['people.0.email' => trans('hams.invite_failed')]);

        $this->assertDatabaseMissing('users', ['email' => 'mia@harborhouse.test']);
        Queue::assertNothingPushed();
    }

    public function test_a_failed_invite_email_leaves_no_account_behind()
    {
        $property = $this->property();
        $this->breakTheMailServer();

        $this->actingAs($this->member('Super Admin'))->post(route('hams.access.store'), [
            'first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'company_id' => $property->id,
        ])->assertSessionHasErrors(['people.0.email' => trans('hams.invite_failed')]);
        $this->post(route('hams.properties.invite', $property->id), [
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@harborhouse.test',
        ])->assertSessionHas('error', trans('hams.invite_failed'));
        $this->actingAs($this->member('Property Admin', $property))->post(route('hams.users.store'), [
            'first_name' => 'Mia', 'email' => 'mia@harborhouse.test', 'role' => 'staff',
        ])->assertSessionHasErrors(['people.0.email' => trans('hams.invite_failed')]);

        $this->assertDatabaseMissing('users', ['email' => 'ana@harborhouse.test']);
        $this->assertDatabaseMissing('users', ['email' => 'mia@harborhouse.test']);
    }

    public function test_the_invite_email_names_the_hotel_and_hams_from_every_form()
    {
        Notification::fake();
        $property = $this->property();
        $this->actingAs($this->member('Super Admin'));
        $this->post(route('hams.access.store'), ['first_name' => 'Ana', 'email' => 'access@harborhouse.test', 'company_id' => $property->id])->assertSessionHasNoErrors();
        $this->post(route('hams.properties.invite', $property->id), ['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'property@harborhouse.test'])
            ->assertSessionHas('success', 'Invite sent to property@harborhouse.test.');
        $this->actingAs($this->member('Property Admin', $property));
        $this->post(route('hams.users.store'), ['first_name' => 'Ana', 'email' => 'staff@harborhouse.test', 'role' => 'staff'])->assertSessionHasNoErrors();

        foreach (['access', 'property', 'staff'] as $form) {
            $invited = User::withoutGlobalScopes()->where('email', $form.'@harborhouse.test')->firstOrFail();
            Notification::assertSentTo($invited, HamsInviteNotification::class, function (HamsInviteNotification $notification) use ($property, $invited) {
                $mail = $notification->toMail();
                $body = (string) $mail->render();
                $this->assertSame('You are invited to HAMS at '.$property->name, $mail->subject);
                // Decoded: the mail template writes an apostrophe as it is, unlike e().
                $this->assertStringContainsString('Hospitality Asset Management System) for '.$property->name, html_entity_decode($body, ENT_QUOTES));
                $this->assertStringContainsString($invited->email, $body);
                $this->assertStringContainsString('expires after 48 hours', $body);
                $this->assertStringNotContainsString('Snipe', $mail->subject.$body);

                return true;
            });
        }
    }

    public function test_a_super_admin_invite_names_hams_only()
    {
        $superAdmin = $this->member('Super Admin');

        $mail = (new HamsInviteNotification($superAdmin))->toMail();

        $this->assertSame('You are invited to HAMS', $mail->subject);
        $this->assertStringNotContainsString(' for .', (string) $mail->render());
    }

    public function test_invite_emails_are_trimmed_and_lowercased_before_the_uniqueness_check()
    {
        Notification::fake();
        $property = $this->property();
        $this->actingAs($this->member('Property Admin', $property));

        $this->post(route('hams.users.store'), ['first_name' => 'Mia', 'email' => ' Staff@HarborHouse.test ', 'role' => 'staff'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'staff@harborhouse.test', 'username' => 'staff@harborhouse.test']);

        $this->post(route('hams.users.store'), ['first_name' => 'Mia', 'email' => 'STAFF@harborhouse.test', 'role' => 'staff'])
            ->assertSessionHasErrors('people.0.email');
        $this->actingAs($this->member('Super Admin'));
        $this->post(route('hams.access.store'), ['first_name' => 'Mia', 'email' => 'STAFF@harborhouse.test', 'company_id' => $property->id])
            ->assertSessionHasErrors('people.0.email');
        $this->post(route('hams.properties.invite', $property->id), ['first_name' => 'Mia', 'last_name' => 'R', 'email' => 'STAFF@harborhouse.test'])
            ->assertSessionHasErrors('email');
        $this->assertSame(1, User::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', ['staff@harborhouse.test'])->count());
    }

    public function test_a_property_id_longer_than_18_digits_is_not_found()
    {
        $this->actingAs($this->member('Super Admin'))
            ->get('/properties/99999999999999999999')
            ->assertNotFound();
    }
}
