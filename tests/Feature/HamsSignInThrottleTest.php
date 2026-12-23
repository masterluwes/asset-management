<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

/**
 * TI2-186: trying many usernames from one address is slowed down, but people who signed in on that
 * browser before still get in, so one guest on the hotel wifi can't lock out the staff.
 */
class HamsSignInThrottleTest extends TestCase
{
    private function signIn(string $ip, string $username, string $password, ?string $known = null)
    {
        $request = $this->from('/login')->withServerVariables(['REMOTE_ADDR' => $ip]);
        if ($known !== null) {
            $request = $request->withCookie(LoginController::KNOWN_COOKIE, $known);
        }

        return $request->post('/login', ['username' => $username, 'password' => $password]);
    }

    public function test_many_usernames_from_one_address_are_slowed_down_but_people_known_on_the_browser_get_in()
    {
        $ana = User::factory()->create(['username' => 'ana', 'password' => Hash::make('Harbor-House-2026!')]);
        $ben = User::factory()->create(['username' => 'ben', 'password' => Hash::make('Harbor-House-2026!')]);

        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];

        $response = $this->signIn('10.0.0.5', 'ana', 'Harbor-House-2026!');
        $known = $response->getCookie(LoginController::KNOWN_COOKIE)?->getValue();
        $this->assertNotNull($known);
        // Encrypted, out of reach of scripts, and holding no username.
        $this->assertTrue($response->getCookie(LoginController::KNOWN_COOKIE, false)->isHttpOnly());
        $this->assertStringNotContainsString('ana', $known);
        $this->assertStringNotContainsString('{', $response->getCookie(LoginController::KNOWN_COOKIE, false)->getValue());
        $this->assertAuthenticatedAs($ana);
        auth()->logout();

        for ($i = 0; $i < LoginController::ADDRESS_LIMIT; $i++) {
            $this->signIn('10.0.0.5', "guess-{$i}", 'wrong')->assertStatus(302)->assertSessionDoesntHaveErrors('username');
        }

        // IT sees it once in the security log.
        $this->assertCount(1, $securityLog->getRecords());
        $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Many failed sign-ins from one address'
            && $record->context['ip'] === '10.0.0.5' && $record->context['count'] === LoginController::ADDRESS_LIMIT));

        // The next try from that address waits, even with the right password, for someone new on this browser.
        $this->signIn('10.0.0.5', 'ben', 'Harbor-House-2026!')->assertRedirect('/login')
            ->assertSessionHasErrors(['username' => trans('auth.throttle', ['minutes' => LoginController::ADDRESS_WINDOW_SECONDS / 60])]);
        $this->assertGuest();

        // Ana signed in on this browser before, so she still gets in; so does anyone from another address.
        $this->signIn('10.0.0.5', 'ana', 'Harbor-House-2026!', $known)->assertRedirect();
        $this->assertAuthenticatedAs($ana);
        auth()->logout();
        $this->signIn('10.0.0.9', 'ben', 'Harbor-House-2026!')->assertRedirect();
        $this->assertAuthenticatedAs($ben);
    }
}
