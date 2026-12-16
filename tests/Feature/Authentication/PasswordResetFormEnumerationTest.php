<?php

namespace Tests\Feature\Authentication;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/*
 * Regression coverage for GHSA-f7hg-289f-972m (CWE-203 Observable Discrepancy).
 * GET /password/reset/{token}?email=... used to render the form (200) when the
 * email matched an account and redirect (302) otherwise, giving an
 * unauthenticated caller a reliable existence oracle.
 */
class PasswordResetFormEnumerationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // ResetPasswordController registers 'throttle:10,1' in its
        // constructor. The array cache driver keeps counters alive across
        // tests, so a prior run could trip the limit before the current
        // test gets its first request through. Clear it.
        Cache::flush();

        // CheckForSetup redirects every request to /setup when the users
        // table is empty, which would mask the enumeration behavior under
        // test. Seed one unrelated user so setup is considered complete.
        User::factory()->create();
    }

    public function test_known_and_unknown_emails_return_identical_responses(): void
    {
        $known = User::factory()->create([
            'email' => 'known-user@example.test',
            'activated' => 1,
        ]);

        $knownResponse = $this->get('/password/reset/arbitrary-token?email='.urlencode($known->email));
        $unknownResponse = $this->get('/password/reset/arbitrary-token?email=unknown-user@example.test');

        $knownResponse->assertStatus(200);
        $unknownResponse->assertStatus(200);
    }

    public function test_unknown_email_gets_the_same_page_as_a_known_email_without_leaking_existence(): void
    {
        // HAMS: a link that cannot work shows a "link used or expired" notice instead of the form. The page is
        // identical whether or not the email is in the users table.
        User::factory()->create(['email' => 'known-user@example.test', 'activated' => 1]);

        $known = $this->get('/password/reset/arbitrary-token?email=known-user@example.test');
        $unknown = $this->get('/password/reset/arbitrary-token?email=never-registered@example.test');

        $unknown->assertStatus(200)->assertSee(trans('hams.link_used'))->assertDontSee('name="password"', false);
        // Only the <main> part: Livewire adds its assets to just one response per test run, depending on test order.
        $main = fn ($response) => preg_replace('/^.*(<main.*<\/main>).*$/s', '$1', $response->getContent());
        $this->assertSame($main($known), $main($unknown));
    }

    public function test_form_does_not_redirect_for_unknown_email(): void
    {
        /*
         * The old vulnerable branch sent unknown emails to a 302 with the
         * 'passwords.token' flash. Any 3xx on this endpoint re-opens the
         * enumeration oracle.
         */
        $response = $this->get('/password/reset/arbitrary-token?email=unknown@example.test');

        $this->assertLessThan(300, $response->status());
        $this->assertGreaterThanOrEqual(200, $response->status());
    }
}
