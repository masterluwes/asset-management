<?php

namespace Tests\Feature;

use App\Helpers\HamsTime;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * FR-04 (edit and move an asset) and FR-05 (retire and reinstate it, never delete it).
 */
class HamsAssetRecordTest extends TestCase
{
    private int $property;

    private int $television;

    private int $minibar;

    private int $inUse;

    private int $storage;

    private int $retired;

    private int $room301;

    private int $room302;

    private int $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->television = AssetModel::factory()->create(['name' => 'Hotel TV',
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset'])->id])->id;
        $this->minibar = AssetModel::factory()->create(['name' => 'Minibar 40L',
            'category_id' => Category::factory()->create(['name' => 'Minibar', 'category_type' => 'asset'])->id])->id;
        $this->inUse = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->storage = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In storage'])->id;
        $this->retired = Statuslabel::factory()->archived()->create(['name' => 'Retired'])->id;
        $this->property = $this->property('MNL-01');
        $floor = DB::table('locations')->insertGetId(['name' => '3', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 3]);
        $this->room301 = $this->room($this->property, $floor, '301');
        $this->room302 = $this->room($this->property, $floor, '302');
        $this->asset = $this->asset($this->property, $this->room301, 'MNL-01-00001', ['serial' => 'SN-1', 'status_id' => $this->storage]);
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    private function room(int $property, int $floor, string $number): int
    {
        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => 'guest_room']);
    }

    private function asset(int $property, int $room, string $tag, array $extra = []): int
    {
        return DB::table('assets')->insertGetId($extra + ['asset_tag' => $tag, 'company_id' => $property, 'location_id' => $room,
            'rtd_location_id' => $room, 'model_id' => $this->television, 'status_id' => $this->inUse,
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    }

    private function member(string $role = 'Property Admin', string $permissions = '{}', ?int $property = null): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => $permissions]);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($property ?? $this->property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function version(): string
    {
        // The Move page has it; a retired asset cannot move, and its page has it in the Reinstate form.
        $page = $this->get("/asset-registry/$this->asset/move");
        preg_match('/name="version" value="([^"]*)"/', ($page->isRedirect() ? $this->get("/asset-registry/$this->asset") : $page)->getContent(), $match);

        return html_entity_decode($match[1]);
    }

    private function edit(array $changes = []): array
    {
        $data = $changes + ['model_id' => $this->television, 'status_id' => $this->storage, 'serial' => 'SN-1', 'version' => $this->version()];

        // The model is picked from its category (TI2-181).
        return $data + ['category_id' => is_numeric($data['model_id']) ? DB::table('models')->where('id', $data['model_id'])->value('category_id') : null];
    }

    public function test_page_renders()
    {
        $this->member();
        $this->get("/asset-registry/$this->asset")->assertOk()->assertSee('MNL-01-00001')->assertSee('History')
            ->assertSee('Edit details')->assertSee('Retire asset')->assertSee(route('hams.assets.move.form', $this->asset), false);
        $this->get("/asset-registry/$this->asset/move")->assertOk()->assertSee('Move to another room')->assertSee('Floor 3 · Room 301')->assertSee('Move asset');
        $this->get("/asset-registry/$this->asset/edit")->assertOk()->assertSee('The tag never changes.')->assertSee('MNL-01-00001');
        $this->get("/asset-registry/$this->asset/retire")->assertOk()->assertSee('Broken beyond repair');
        $this->get('/asset-registry')->assertSee(route('hams.assets.show', $this->asset), false);
    }

    public function test_an_edit_cannot_end_a_repair()
    {
        $repair = Statuslabel::factory()->create(['name' => 'Being serviced', 'deployable' => 0, 'pending' => 0, 'archived' => 0])->id;
        DB::table('assets')->where('id', $this->asset)->update(['status_id' => $repair]);
        DB::table('hams_repairs')->insert(['company_id' => $this->property, 'asset_id' => $this->asset, 'sent_at' => now()]);
        $this->member();

        $this->get("/asset-registry/$this->asset/edit")->assertOk()->assertSee('This asset is in repair.')->assertDontSee('>In use</option>', false);
        $this->patch("/asset-registry/$this->asset", $this->edit(['status_id' => $this->inUse]))->assertSessionHasErrors('status_id');
        $this->assertDatabaseHas('assets', ['id' => $this->asset, 'status_id' => $repair]);

        // Its other details can still change.
        $this->patch("/asset-registry/$this->asset", $this->edit(['status_id' => $repair, 'notes' => 'Bracket is loose']))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('hams_repairs')->value('closed_at'));
    }

    public function test_requires_permission()
    {
        // Staff without "Manage assets" may open the asset page (TI2-185) but not change it.
        $this->member('Staff');
        $this->get("/asset-registry/$this->asset")->assertOk()->assertDontSee('Edit details')->assertDontSee("/asset-registry/$this->asset/move");
        $this->get("/asset-registry/$this->asset/move")->assertForbidden();
        $this->get("/asset-registry/$this->asset/edit")->assertForbidden();
        $this->post("/asset-registry/$this->asset/move", ['room_id' => $this->room302, 'version' => 'x'])->assertForbidden();
        // TI2-26: the list links the tag for everyone who can open the asset page.
        $this->get('/room-assets')->assertSee(route('hams.assets.show', $this->asset), false);

        // Staff with the "Manage assets" permission may edit and move, but never retire.
        $this->member('Staff', '{"assets.edit":"1"}');
        $this->get('/room-assets')->assertSee(route('hams.assets.show', $this->asset), false);
        $this->get("/asset-registry/$this->asset")->assertOk()->assertDontSee('Retire asset');
        $this->patch("/asset-registry/$this->asset", $this->edit(['notes' => 'Checked']))->assertSessionHasNoErrors();
        $this->get("/asset-registry/$this->asset/retire")->assertForbidden();
        $this->post("/asset-registry/$this->asset/retire", ['reason' => 'lost', 'retired_on' => HamsTime::today(), 'confirm' => 1, 'version' => 'x'])->assertForbidden();

        // Maintenance Personnel may open it read-only (TI2-185), even with "Manage assets".
        $this->member('Maintenance Personnel', '{"assets.edit":"1"}');
        $this->get("/asset-registry/$this->asset")->assertOk()->assertDontSee('Edit details');
        $this->patch("/asset-registry/$this->asset", ['notes' => 'x'])->assertForbidden();

        $this->member('Unrelated group');
        $this->get("/asset-registry/$this->asset")->assertForbidden();
        $this->patch("/asset-registry/$this->asset", ['notes' => 'x'])->assertForbidden();
        $this->actingAs(User::factory()->superuser()->create());
        $this->get("/asset-registry/$this->asset")->assertForbidden();
        $this->assertSame(1, DB::table('hams_asset_history')->count());
    }

    public function test_another_propertys_asset_is_not_found_and_logged()
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $theirs = $this->property('CEB-01');
        $theirRoom = $this->room($theirs, DB::table('locations')->insertGetId(['name' => '1', 'company_id' => $theirs, 'hams_type' => 'floor', 'hams_sort_order' => 1]), '101');
        $theirAsset = $this->asset($theirs, $theirRoom, 'CEB-01-00001');
        $intruder = $this->member();

        $this->get('/asset-registry/999999')->assertNotFound();
        $this->assertCount(0, $securityLog->getRecords());
        $this->get("/asset-registry/$theirAsset")->assertNotFound();
        $this->get("/asset-registry/$theirAsset/move")->assertNotFound();
        $this->patch("/asset-registry/$theirAsset", ['notes' => 'x'])->assertSessionHasErrors();
        $this->post("/asset-registry/$this->asset/move", ['room_id' => $theirRoom, 'version' => $this->version()])
            ->assertSessionHasErrors(['room_id' => 'Choose a room of this property.']);
        $this->assertSame($this->room301, (int) DB::table('assets')->where('id', $this->asset)->value('location_id'));
        $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->context['user_id'] === $intruder->id
            && $record->context['model'] === Asset::class && $record->context['ids'] === [$theirAsset]));
        $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->context['ids'] === [$theirRoom]));
    }

    public function test_edit_keeps_the_tag_and_records_old_and_new_values()
    {
        $this->asset($this->property, $this->room302, 'MNL-01-00002', ['serial' => 'SN-TAKEN']);
        $admin = $this->member();

        $this->patch("/asset-registry/$this->asset", $this->edit(['model_id' => '']))->assertSessionHasErrors('model_id');
        $this->patch("/asset-registry/$this->asset", $this->edit(['status_id' => $this->retired]))->assertSessionHasErrors('status_id');
        $this->patch("/asset-registry/$this->asset", $this->edit(['serial' => ' sn-taken ']))
            ->assertSessionHasErrors(['serial' => 'This serial number is already registered.']);
        $this->from("/asset-registry/$this->asset/edit")->patch("/asset-registry/$this->asset", $this->edit(['serial' => ['x'], 'name' => ['y'], 'notes' => ['z']]))
            ->assertRedirect("/asset-registry/$this->asset/edit")->assertSessionHasErrors(['serial', 'name', 'notes']);
        $this->get("/asset-registry/$this->asset/edit")->assertOk();
        $this->patch("/asset-registry/$this->asset", $this->edit())->assertSessionHas('success', 'Nothing was changed.');

        $this->patch("/asset-registry/$this->asset", $this->edit(['asset_tag' => 'HACKED', 'model_id' => $this->minibar,
            'status_id' => $this->inUse, 'serial' => 'sn-1', 'notes' => 'Door hinge replaced', 'old_label' => 'OLD 7', 'room_id' => '']))
            ->assertRedirect("/asset-registry/$this->asset")->assertSessionHas('success', 'Asset saved.');

        $this->assertDatabaseHas('assets', ['id' => $this->asset, 'asset_tag' => 'MNL-01-00001', 'model_id' => $this->minibar,
            'status_id' => $this->inUse, 'serial' => 'sn-1', 'notes' => 'Door hinge replaced', 'hams_old_label' => 'OLD 7',
            'location_id' => $this->room301]);
        $event = DB::table('hams_asset_history')->where('asset_id', $this->asset)->where('action', 'updated')->first();
        $this->assertSame($admin->id, (int) $event->actor_id);
        $this->assertSame('Property Admin', $event->role);
        // MySQL JSON columns reorder keys (MariaDB and SQLite keep them), so compare the content, not the order.
        $this->assertEquals([
            'Model' => ['old' => 'Hotel TV', 'new' => 'Minibar 40L'], 'Status' => ['old' => 'In storage', 'new' => 'In use'],
            'Serial' => ['old' => 'SN-1', 'new' => 'sn-1'], 'Old label' => ['old' => null, 'new' => 'OLD 7'],
            'Notes' => ['old' => null, 'new' => 'Door hinge replaced'],
        ], json_decode($event->changes, true));
        $this->get("/asset-registry/$this->asset/history")->assertSee('Edited')->assertSee('Hotel TV')->assertSee('Minibar 40L');
    }

    public function test_a_change_made_after_the_form_was_opened_is_refused()
    {
        $this->member();
        $stale = $this->version();
        // HAMS usernames are email addresses; the message names the person instead.
        $this->member()->update(['username' => 'other@hams.test', 'first_name' => 'Olive', 'last_name' => 'Reyes', 'display_name' => null]);
        $this->patch("/asset-registry/$this->asset", $this->edit(['notes' => 'First']))->assertSessionHasNoErrors();

        $this->member();
        $this->patch("/asset-registry/$this->asset", $this->edit(['notes' => 'Second', 'version' => $stale]))
            ->assertSessionHasErrors('version');
        $this->assertStringContainsString('Olive Reyes', session('errors')->first('version'));
        $this->assertStringNotContainsString('other@hams.test', session('errors')->first('version'));
        $this->post("/asset-registry/$this->asset/move", ['room_id' => $this->room302, 'version' => $stale])->assertSessionHasErrors('version');
        $this->assertDatabaseHas('assets', ['id' => $this->asset, 'notes' => 'First', 'location_id' => $this->room301]);
    }

    public function test_move_changes_the_room_and_keeps_the_tag()
    {
        $this->member();
        $this->post("/asset-registry/$this->asset/move", ['room_id' => $this->room301, 'version' => $this->version()])
            ->assertSessionHasErrors(['room_id' => 'The asset is already in this room.']);
        $this->post("/asset-registry/$this->asset/move", ['room_id' => '', 'version' => $this->version()])->assertSessionHasErrors('room_id');

        $this->post("/asset-registry/$this->asset/move", ['room_id' => $this->room302, 'reason' => 'Guest request', 'version' => $this->version()])
            ->assertSessionHas('success', 'Asset moved.');
        $this->assertDatabaseHas('assets', ['id' => $this->asset, 'asset_tag' => 'MNL-01-00001', 'location_id' => $this->room302, 'rtd_location_id' => $this->room302]);
        $this->assertDatabaseHas('hams_asset_history', ['asset_id' => $this->asset, 'action' => 'moved',
            'summary' => 'Moved from 3 · 301 to 3 · 302', 'reason' => 'Guest request']);
        $this->get('/room-assets?room='.$this->room302)->assertSee('MNL-01-00001');
        $this->get('/room-assets?room='.$this->room301)->assertDontSee('MNL-01-00001');
    }

    public function test_retire_and_reinstate()
    {
        $this->member();
        $retire = fn (array $data) => $this->post("/asset-registry/$this->asset/retire",
            $data + ['reason' => 'broken', 'retired_on' => HamsTime::today(), 'confirm' => 1, 'version' => $this->version()]);

        $retire(['confirm' => null])->assertSessionHasErrors('confirm');
        $retire(['reason' => ''])->assertSessionHasErrors('reason');
        $retire(['reason' => 'other'])->assertSessionHasErrors('note');
        $retire(['retired_on' => HamsTime::local(now()->addDay())->toDateString()])->assertSessionHasErrors('retired_on');
        $retire(['reason' => 'other', 'note' => 'Flood damage'])->assertSessionHas('success', 'Asset retired.');

        $this->assertDatabaseHas('assets', ['id' => $this->asset, 'status_id' => $this->retired, 'asset_tag' => 'MNL-01-00001', 'deleted_at' => null]);
        $this->assertDatabaseHas('hams_asset_history', ['asset_id' => $this->asset, 'action' => 'retired', 'reason' => 'Other: Flood damage']);
        $this->get('/asset-registry')->assertDontSee('MNL-01-00001');
        $this->get('/room-assets')->assertDontSee('MNL-01-00001');
        $this->get('/asset-registry?status='.$this->retired)->assertSee('MNL-01-00001');
        // It goes back to the status it had, and the page names that status before and after saving.
        $this->get("/asset-registry/$this->asset")->assertOk()->assertSee('Reinstate asset')->assertSee('Its status will be In storage.')
            ->assertDontSee('back in use')->assertDontSee('Edit details');
        $this->get("/asset-registry/$this->asset/edit")->assertRedirect("/asset-registry/$this->asset");
        $this->get("/asset-registry/$this->asset/move")->assertRedirect("/asset-registry/$this->asset");
        $this->patch("/asset-registry/$this->asset", $this->edit(['notes' => 'x', 'status_id' => $this->inUse]))->assertSessionHasErrors('asset');
        $this->post("/asset-registry/$this->asset/move", ['room_id' => $this->room302, 'version' => $this->version()])->assertSessionHasErrors('asset');

        $this->member('Staff', '{"assets.edit":"1"}');
        $this->post("/asset-registry/$this->asset/reinstate", ['room_id' => $this->room302, 'reason' => 'Found', 'version' => 'x'])->assertForbidden();

        $this->member();
        $this->post("/asset-registry/$this->asset/reinstate", ['room_id' => $this->room302, 'version' => $this->version()])->assertSessionHasErrors('reason');
        $this->post("/asset-registry/$this->asset/reinstate", ['room_id' => $this->room302, 'reason' => 'Retired by mistake', 'version' => $this->version()])
            ->assertSessionHas('success', 'Asset reinstated. Its status is now In storage.');
        $this->assertDatabaseHas('assets', ['id' => $this->asset, 'status_id' => $this->storage, 'location_id' => $this->room302, 'asset_tag' => 'MNL-01-00001']);
        $this->assertDatabaseHas('hams_asset_history', ['asset_id' => $this->asset, 'action' => 'reinstated', 'reason' => 'Retired by mistake']);
        $this->get('/room-assets?room='.$this->room302)->assertSee('MNL-01-00001');
    }

    public function test_assets_are_never_deleted()
    {
        $this->expectException(HttpException::class);
        try {
            Asset::find($this->asset)->delete();
        } finally {
            $this->assertDatabaseHas('assets', ['id' => $this->asset, 'deleted_at' => null]);
        }
    }

    public function test_history_cannot_be_changed()
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Enforced by MySQL triggers.');
        }
        $this->member();
        $this->patch("/asset-registry/$this->asset", $this->edit(['notes' => 'x']));
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('hams_asset_history')->delete();
    }

    public function test_an_id_longer_than_18_digits_is_not_found_instead_of_a_server_error()
    {
        $this->member();
        $huge = '99999999999999999999';

        foreach (['', '/condition', '/edit', '/retire'] as $page) {
            $this->get("/asset-registry/{$huge}{$page}")->assertNotFound();
        }
        $this->patch("/asset-registry/{$huge}")->assertNotFound();
        foreach (['move', 'retire', 'reinstate'] as $action) {
            $this->post("/asset-registry/{$huge}/{$action}")->assertNotFound();
        }
    }
}
