<?php

namespace Tests\Feature\PropertyIsolation;

use App\Models\Asset;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

/**
 * TI2-70: opening a real record of another property is refused as "not found"
 * and written to the security log with the user, the request and the time.
 */
class BlockedCrossPropertyRequestsAreLoggedTest extends TestCase
{
    private TestHandler $securityLog;

    private User $userInPropertyA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settings->enableMultipleFullCompanySupport();

        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $this->securityLog = Log::channel('security')->getLogger()->getHandlers()[0];

        $this->userInPropertyA = Company::factory()->create()->users()->save(User::factory()->viewAssets()->make());
    }

    public function test_opening_another_propertys_asset_is_not_found_and_logged(): void
    {
        $assetInPropertyB = Asset::factory()->for(Company::factory())->create();

        $this->actingAs($this->userInPropertyA)
            ->get(route('hardware.show', $assetInPropertyB->id))
            ->assertRedirect(route('hardware.index'))
            ->assertSessionHas('error');

        $this->assertCount(1, $this->securityLog->getRecords());
        $this->assertTrue($this->securityLog->hasWarningThatPasses(
            fn (LogRecord $record) => $record->message === 'Blocked cross-property request'
                && $record->context['user_id'] === $this->userInPropertyA->id
                && $record->context['method'] === 'GET'
                && $record->context['url'] === route('hardware.show', $assetInPropertyB->id)
                && $record->context['model'] === Asset::class
                && $record->context['ids'] === [$assetInPropertyB->id]
        ));
    }

    public function test_opening_an_asset_that_does_not_exist_is_not_logged(): void
    {
        $this->actingAs($this->userInPropertyA)
            ->get(route('hardware.show', 999999))
            ->assertRedirect(route('hardware.index'));

        $this->assertCount(0, $this->securityLog->getRecords());
    }

    public function test_the_not_found_message_is_the_same_as_for_a_missing_asset(): void
    {
        $assetInPropertyB = Asset::factory()->for(Company::factory())->create();

        $blocked = $this->actingAs($this->userInPropertyA)->get(route('hardware.show', $assetInPropertyB->id));
        $missing = $this->actingAs($this->userInPropertyA)->get(route('hardware.show', 999999));

        $this->assertSame($missing->getSession()->get('error'), $blocked->getSession()->get('error'));
    }
}
