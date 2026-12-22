<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottleRefusedRequests;
use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use RuntimeException;
use Tests\TestCase;

class HamsErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        User::factory()->create(); // with no user at all, every page redirects to the setup wizard
        Route::middleware('web')->get('/_test/forbidden', fn () => abort(403, 'Policy AssetPolicy::view denied'));
        Route::middleware('web')->get('/_test/broken', fn () => throw new RuntimeException('SQLSTATE[42S02] table hams_secret missing'));
    }

    public function test_not_found_no_access_and_server_error_are_plain_pages_with_a_way_back_and_a_reference_code(): void
    {
        $this->get('/no-such-page')->assertNotFound()
            ->assertSee('Page not found')->assertSee('Go back')->assertSee('Reference code')->assertDontSee('Sad panda');

        $this->get('/_test/forbidden')->assertForbidden()
            ->assertSee('You can&#039;t open this page', false)->assertSee('Go back')->assertDontSee('AssetPolicy');
    }

    public function test_a_server_error_shows_no_technical_details_and_its_code_is_in_the_log(): void
    {
        config(['logging.channels.test' => ['driver' => 'monolog', 'handler' => TestHandler::class], 'logging.default' => 'test']);
        $log = Log::channel('test')->getLogger()->getHandlers()[0];

        $response = $this->get('/_test/broken')->assertStatus(500)
            ->assertSee('Something went wrong')->assertSee('Go back')
            ->assertDontSee('SQLSTATE')->assertDontSee('hams_secret')->assertDontSee('RuntimeException')->assertDontSee('vendor/laravel');

        $code = Context::get('error_reference');
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $code);
        $response->assertSee($code);
        $this->assertTrue($log->hasErrorThatPasses(fn (LogRecord $record) => ($record->extra['error_reference'] ?? $record->context['error_reference'] ?? null) === $code));
    }

    public function test_logs_cannot_be_downloaded(): void
    {
        foreach (['/storage/logs/laravel.log', '/storage/logs/security.log', '/../storage/logs/laravel.log', '/logs/laravel.log'] as $path) {
            $this->get($path)->assertNotFound()->assertDontSee('production.ERROR');
        }
    }

    public function test_a_guest_probing_from_one_address_is_slowed_down_and_logged_once_but_sign_in_and_staff_still_work(): void
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];

        // A page's missing pictures are not probing.
        for ($i = 0; $i < ThrottleRefusedRequests::LIMIT + 5; $i++) {
            $this->get("/img/missing-{$i}.png")->assertNotFound();
        }
        $this->assertCount(0, $securityLog->getRecords());

        // Saying "I'm an image" doesn't skip the count.
        for ($i = 0; $i < ThrottleRefusedRequests::LIMIT; $i++) {
            $this->get("/wp-admin/probe-{$i}.php", ['Sec-Fetch-Dest' => 'image'])->assertNotFound();
        }
        $this->get('/_test/forbidden')->assertStatus(429)->assertSee('Too many tries')->assertSee('Reference code')->assertHeader('Retry-After');

        $this->assertCount(1, $securityLog->getRecords());
        $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Repeated not found or no access'
            && $record->context['ip'] === '127.0.0.1' && $record->context['count'] === ThrottleRefusedRequests::LIMIT));

        // Sign in still opens and still takes a try, and staff behind the same address aren't blocked.
        $this->get('/login')->assertOk();
        $this->assertNotSame(429, $this->post('/login', ['username' => 'nobody', 'password' => 'wrong'])->getStatusCode());
        $this->actingAs(User::factory()->create())->get('/_test/forbidden')->assertForbidden();
    }

    public function test_a_signed_in_user_is_counted_by_account_and_logged_but_never_blocked(): void
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $user = User::factory()->create();

        for ($i = 0; $i < ThrottleRefusedRequests::LIMIT + 5; $i++) {
            $this->actingAs($user)->get('/_test/forbidden')->assertForbidden();
        }

        $this->assertCount(1, $securityLog->getRecords());
        $this->assertSame($user->id, $securityLog->getRecords()[0]->context['user_id']);
    }

    public function test_unknown_urls_from_a_signed_in_user_count_against_the_account_not_the_shared_address(): void
    {
        // A URL that matches no route skips the web group, so only the session cookie says who is signed in.
        $user = User::factory()->create();
        $session = app('session')->driver();
        $session->put(Auth::guard('web')->getName(), $user->id);
        $session->save();
        $sessionId = $session->getId();
        $session->flush(); // only the cookie knows, as on a real request

        for ($i = 0; $i < ThrottleRefusedRequests::LIMIT + 5; $i++) {
            $this->withCookie(config('session.cookie'), $sessionId)->get("/no-such-page-{$i}")->assertNotFound();
        }

        $this->assertSame(ThrottleRefusedRequests::LIMIT + 5, RateLimiter::attempts('refused:user:'.$user->id));
        $this->assertSame(0, RateLimiter::attempts('refused:ip:127.0.0.1'));
        // So a guest on the same hotel wifi can still use forgot password.
        $this->defaultCookies = [];
        $this->get('/password/reset')->assertOk();
    }

    public function test_an_expired_session_shows_a_plain_page_and_refused_pages_put_their_code_in_the_log(): void
    {
        config(['logging.channels.test' => ['driver' => 'monolog', 'handler' => TestHandler::class], 'logging.default' => 'test']);
        $log = Log::channel('test')->getLogger()->getHandlers()[0];
        Route::middleware('web')->post('/_test/expired', fn () => throw new TokenMismatchException);

        $this->post('/_test/expired')->assertStatus(419)
            ->assertSee('Your session expired')->assertSee('Sign in again')->assertSee('Reference code');

        $code = Context::get('error_reference');
        $this->assertTrue($log->hasInfoThatPasses(fn (LogRecord $record) => $record->message === 'Error page shown'
            && $record->context['status'] === 419 && ($record->extra['error_reference'] ?? $record->context['error_reference'] ?? null) === $code));
    }

    public function test_a_server_error_is_logged_once(): void
    {
        config(['logging.channels.test' => ['driver' => 'monolog', 'handler' => TestHandler::class], 'logging.default' => 'test']);
        $log = Log::channel('test')->getLogger()->getHandlers()[0];

        $this->get('/_test/broken')->assertStatus(500);

        $this->assertCount(1, $log->getRecords());
    }
}
