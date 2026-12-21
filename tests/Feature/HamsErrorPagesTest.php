<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottleRefusedRequests;
use App\Models\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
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

    public function test_repeated_not_found_from_one_address_is_slowed_down_and_logged_once(): void
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];

        // A page's missing pictures are not probing.
        for ($i = 0; $i < ThrottleRefusedRequests::LIMIT + 5; $i++) {
            $this->get("/img/missing-{$i}.png", ['Sec-Fetch-Dest' => 'image'])->assertNotFound();
        }
        $this->assertCount(0, $securityLog->getRecords());

        for ($i = 0; $i < ThrottleRefusedRequests::LIMIT; $i++) {
            $this->get("/wp-admin/probe-{$i}.php")->assertNotFound();
        }
        $this->get('/_test/forbidden')->assertStatus(429)->assertSee('Too many tries')->assertSee('Reference code')->assertHeader('Retry-After');
        $this->get('/login')->assertStatus(429);

        $this->assertCount(1, $securityLog->getRecords());
        $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Repeated not found or no access'
            && $record->context['ip'] === '127.0.0.1' && $record->context['count'] === ThrottleRefusedRequests::LIMIT));
    }
}
