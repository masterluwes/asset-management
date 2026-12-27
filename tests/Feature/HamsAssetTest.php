<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

class HamsAssetTest extends TestCase
{
    private int $television;

    private int $minibar;

    private int $ready;

    private int $retired;

    protected function setUp(): void
    {
        parent::setUp();
        $this->television = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset', 'hams_code' => 'TV'])->id,
        ])->id;
        $this->minibar = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Minibar', 'category_type' => 'asset', 'hams_code' => 'MB'])->id,
        ])->id;
        $this->ready = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->retired = Statuslabel::factory()->archived()->create(['name' => 'Retired'])->id;
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    /** The property's Engineering department (ENG), which new tags contain. */
    private function department(int $property): int
    {
        return DB::table('departments')->where('company_id', $property)->where('hams_code', 'ENG')->value('id')
            ?? DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $property, 'created_at' => now()]);
    }

    /** The model's category and a purchase date, which registering needs (TI2-181). */
    private function kind(int $model): array
    {
        return ['category_id' => DB::table('models')->where('id', $model)->value('category_id'), 'purchase_date' => '2026-01-15'];
    }

    private function member(int $property, string $role = 'Property Admin', string $permissions = '{}'): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => $permissions]);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function floor(int $property, string $name, int $order): int
    {
        return DB::table('locations')->insertGetId(['name' => $name, 'company_id' => $property, 'hams_type' => 'floor', 'hams_sort_order' => $order]);
    }

    private function room(int $property, int $floor, string $number): int
    {
        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => 'guest_room']);
    }

    private function asset(int $property, ?int $room, string $tag, array $extra = []): void
    {
        DB::table('assets')->insert($extra + ['asset_tag' => $tag, 'company_id' => $property, 'location_id' => $room,
            'model_id' => $this->television, 'status_id' => $this->ready, 'created_at' => now()]);
    }

    private function tags(string $query = ''): array
    {
        $page = $this->get('/asset-registry'.$query)->assertOk();
        preg_match_all('/data-row-link>[^<]*<\/a>\s*<small>([^<\s,]+)/', $page->getContent(), $matches);

        return $matches[1];
    }

    public function test_page_renders()
    {
        $property = $this->property('MNL-01');
        $this->member($property);
        $this->get('/asset-registry')->assertOk()->assertSee('Asset registry')->assertSee('Hotel MNL-01');
        foreach (['Staff', 'Maintenance Personnel'] as $role) {
            $this->member($property, $role);
            $this->get('/room-assets')->assertOk()->assertSee('Room assets')->assertSee('Hotel MNL-01');
        }
    }

    public function test_requires_permission()
    {
        $property = $this->property('MNL-01');
        $this->actingAs(User::factory()->superuser()->create());
        $this->get('/asset-registry')->assertForbidden();
        foreach (['Staff', 'Maintenance Personnel', 'Unrelated group'] as $role) {
            $this->member($property, $role);
            $this->get('/asset-registry')->assertForbidden();
        }
        $this->get('/room-assets')->assertForbidden();
    }

    public function test_sidebar_offers_asset_registry_to_property_admin_and_room_assets_to_staff()
    {
        $property = $this->property('MNL-01');
        $this->member($property);
        $this->get('/workspace')->assertSee('asset-registry')->assertDontSee('room-assets');
        $this->member($property, 'Staff');
        $this->get('/workspace')->assertSee('room-assets')->assertDontSee('asset-registry');
        $this->member($property, 'Maintenance Personnel');
        // Their dashboard links to the asset list and to assets, never to the registry itself.
        $this->get('/workspace')->assertDontSee('href="'.route('hams.assets.index').'"', false)->assertSee(route('hams.assets.rooms'));
    }

    public function test_filters_work_alone_and_combined_and_keep_natural_order()
    {
        $property = $this->property('MNL-01');
        $first = $this->floor($property, '1', 1);
        $second = $this->floor($property, '2', 2);
        $room101 = $this->room($property, $first, '101');
        $room201 = $this->room($property, $second, '201');
        $room1001 = $this->room($property, $second, '1001');
        $this->asset($property, $room1001, 'MNL-0003');
        $this->asset($property, $room201, 'MNL-0010', ['model_id' => $this->minibar, 'hams_old_label' => 'OLD 77']);
        $this->asset($property, $room101, 'MNL-0002', ['serial' => 'SN-ABC']);
        $this->asset($property, $room101, 'MNL-0099', ['status_id' => $this->retired]);
        $this->asset($property, null, 'MNL-0100');
        $this->member($property);

        $this->assertSame(['MNL-0002', 'MNL-0010', 'MNL-0003', 'MNL-0100'], $this->tags());
        $this->get('/asset-registry')->assertSee('4 assets');
        $this->assertSame(['MNL-0002'], $this->tags('?floor='.$first));
        $this->assertSame(['MNL-0010'], $this->tags('?room='.$room201));
        $this->assertSame(['MNL-0002', 'MNL-0003', 'MNL-0100'], $this->tags('?type='.DB::table('models')->where('id', $this->television)->value('category_id')));
        $this->assertSame(['MNL-0099'], $this->tags('?status='.$this->retired));
        $this->assertSame(['MNL-0010'], $this->tags('?q='.urlencode(' mnl  0010 ')));
        $this->assertSame(['MNL-0002'], $this->tags('?q=sn-abc'));
        $this->assertSame(['MNL-0010'], $this->tags('?q=old77'));
        // By the model's name and by the type's name.
        foreach (['models' => 'Dometic Mini', 'categories' => 'Minibar'] as $table => $name) {
            $id = $table === 'models' ? $this->minibar : DB::table('models')->where('id', $this->minibar)->value('category_id');
            DB::table($table)->where('id', $id)->update(['name' => $name]);
        }
        $this->assertSame(['MNL-0010'], $this->tags('?q=dometic'));
        $this->assertSame(['MNL-0010'], $this->tags('?q=minibar'));
        $this->assertSame(['MNL-0003'], $this->tags('?floor='.$second.'&type='.DB::table('models')->where('id', $this->television)->value('category_id')));
        $this->get('/asset-registry?q=zzz')->assertOk()->assertSee('No assets found')->assertSee('Clear filters');
        $this->get('/asset-registry?floor=abc&room=%27%20OR%201=1')->assertOk()->assertSee('4 assets');
        $this->get('/asset-registry?q[]=x')->assertOk()->assertSee('4 assets');
    }

    public function test_search_finds_a_room_by_its_number_first_and_matches_each_word()
    {
        $property = $this->property('MNL-01');
        $floor = $this->floor($property, '3', 1);
        $ground = $this->floor($property, 'Ground', 0);
        DB::table('models')->where('id', $this->television)->update(['name' => 'Samsung 43in']);
        DB::table('models')->where('id', $this->minibar)->update(['name' => 'Dometic Mini']);
        $this->asset($property, $this->room($property, $ground, 'G-01'), 'MNL-0001', ['serial' => 'SN-3010']);
        $this->asset($property, $room = $this->room($property, $floor, '301'), 'MNL-0002');
        $this->asset($property, $room, 'MNL-0003', ['model_id' => $this->minibar]);
        $this->asset($property, $this->room($property, $floor, '1301'), 'MNL-0004');
        $other = $this->property('CEB');
        $this->asset($other, $this->room($other, $this->floor($other, '3', 1), '301'), 'CEB-0001');
        $this->member($property);

        foreach (['301', 'room 301', ' Room  301 '] as $search) {
            $this->assertSame(['MNL-0002', 'MNL-0003', 'MNL-0001'], $this->tags('?q='.urlencode($search)), $search);
        }
        $this->assertSame(['MNL-0001'], $this->tags('?q=g-01'));
        // Every word must match, in any field and any order.
        $this->assertSame(['MNL-0003'], $this->tags('?q='.urlencode('301 dometic')));
        $this->assertSame(['MNL-0001', 'MNL-0002', 'MNL-0004'], $this->tags('?q='.urlencode('43in samsung')));
        $this->assertSame([], $this->tags('?q='.urlencode('301 daikin')));
        $this->assertSame([], $this->tags('?q='.urlencode('room 999')));
    }

    public function test_property_admin_registers_assets_with_automatic_tags()
    {
        $property = $this->property('MNL-01');
        $room = $this->room($property, $this->floor($property, '3', 3), '301');
        $admin = $this->member($property);
        $this->get('/asset-registry')->assertSee('Register asset');
        $this->department($property);
        $this->get('/asset-registry/register')->assertOk()->assertSee('data-property="MNL-01"', false)->assertSee('data-code="ENG"', false);

        // A typed tag and a chosen status are ignored: the system assigns the tag and every new asset starts "In use".
        $this->post('/asset-registry', ['asset_tag' => 'TYPED-TAG', 'model_id' => $this->television, ...$this->kind($this->television), 'status_id' => $this->retired,
            'room_ids' => [$room], 'name' => ' Lobby TV ', 'serial' => 'SN-1', 'old_label' => 'OLD 9', 'notes' => ' Wall mounted ', 'department_id' => $this->department($property)])
            ->assertRedirect('/asset-registry?q=MNL-01-ENG-TV-0001')->assertSessionHas('success', 'Asset MNL-01-ENG-TV-0001 registered.');
        $this->post('/asset-registry', ['model_id' => $this->minibar, ...$this->kind($this->minibar), 'room_ids' => [$room], 'department_id' => $this->department($property)])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assets', ['asset_tag' => 'MNL-01-ENG-TV-0001', 'company_id' => $property, 'location_id' => $room,
            'status_id' => $this->ready, 'name' => 'Lobby TV', 'serial' => 'SN-1', 'hams_old_label' => 'OLD 9',
            'notes' => 'Wall mounted', 'created_by' => $admin->id]);
        $this->assertDatabaseHas('assets', ['asset_tag' => 'MNL-01-ENG-MB-0001', 'location_id' => $room, 'serial' => null, 'status_id' => $this->ready]);
        $this->assertDatabaseHas('hams_asset_history', ['action' => 'registered', 'actor_id' => $admin->id,
            'asset_id' => DB::table('assets')->where('asset_tag', 'MNL-01-ENG-MB-0001')->value('id')]);
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'TYPED-TAG']);
        $this->assertDatabaseHas('action_logs', ['action_type' => 'create', 'item_type' => \App\Models\Asset::class,
            'item_id' => DB::table('assets')->where('asset_tag', 'MNL-01-ENG-TV-0001')->value('id')]);
        $this->get('/asset-registry/register')->assertSee('&quot;ENG-TV&quot;:1', false)->assertSee('&quot;ENG-MB&quot;:1', false);
    }

    public function test_registration_is_validated_and_limited_to_asset_managers()
    {
        $property = $this->property('MNL-01');
        $theirs = $this->property('CEB-01');
        $floor = $this->floor($property, '3', 3);
        $myRoom = $this->room($property, $floor, '301');
        $theirRoom = $this->room($theirs, $this->floor($theirs, '1', 1), '101');
        $this->asset($property, $myRoom, 'OLD-1', ['serial' => 'SN-TV-1']);
        $this->asset($theirs, $theirRoom, 'CEB-1', ['serial' => 'SN-OTHER']);
        $valid = ['model_id' => $this->television, ...$this->kind($this->television), 'room_ids' => [$myRoom], 'department_id' => $this->department($property)];
        $this->member($property);

        $this->post('/asset-registry', ['room_ids' => [$myRoom]])->assertSessionHasErrors(['model_id' => 'Choose an asset model.']);
        // One bad room refuses the whole registration, alone or next to a valid room.
        foreach ([null, [], [$theirRoom], [$floor], [999999], [$myRoom, $theirRoom], 'abc', [['x']]] as $rooms) {
            $this->post('/asset-registry', ['room_ids' => $rooms] + $valid)
                ->assertSessionHasErrors(['room_ids' => 'Choose a room of this property.']);
        }
        $this->get('/asset-registry/register')->assertDontSee('Not placed in a room');
        // Serials are unique within the property, ignoring case; the message names no property.
        $this->post('/asset-registry', ['serial' => ' sn-tv-1 '] + $valid)
            ->assertSessionHasErrors(['serial' => 'This serial number is already registered.']);
        $this->assertSame(2, DB::table('assets')->count());
        // Arrays from a tampered request go back to the form with an error, and the form still renders.
        $this->from('/asset-registry/register')->post('/asset-registry', ['serial' => ['x'], 'name' => ['y'], 'old_label' => ['z']] + $valid)
            ->assertRedirect('/asset-registry/register')->assertSessionHasErrors(['serial', 'name', 'old_label']);
        $this->get('/asset-registry/register')->assertOk();
        $this->post('/asset-registry', ['serial' => 'SN-OTHER'] + $valid)->assertSessionHasNoErrors();
        $this->post('/asset-registry', $valid)->assertSessionHasNoErrors();
        $this->post('/asset-registry', $valid)->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('assets')->count());

        foreach (['Staff', 'Maintenance Personnel'] as $role) {
            $this->member($property, $role);
            $this->get('/asset-registry/register')->assertForbidden();
            $this->post('/asset-registry', $valid)->assertForbidden();
        }
        $this->actingAs(User::factory()->superuser()->create());
        $this->post('/asset-registry', $valid)->assertForbidden();
        $this->assertSame(5, DB::table('assets')->count());

        // Staff with "Manage assets" may register, and land on Room assets since they have no registry.
        $staff = $this->member($property, 'Staff', '{"assets.edit":"1"}');
        $this->get('/asset-registry/register')->assertOk()->assertSee('&quot;ENG-TV&quot;:3', false);
        $this->post('/asset-registry', $valid)->assertRedirect('/room-assets?q=MNL-01-ENG-TV-0004');
        $this->get('/room-assets')->assertSee('Register asset');
        $this->assertDatabaseHas('hams_asset_history', ['action' => 'registered', 'actor_id' => $staff->id, 'role' => 'Staff']);
    }

    public function test_the_same_form_sent_twice_registers_once_and_a_changed_one_registers_again()
    {
        $property = $this->property('MNL-01');
        $room = $this->room($property, $this->floor($property, '3', 1), '301');
        $this->member($property);
        $form = ['form_token' => (string) \Illuminate\Support\Str::uuid(), 'model_id' => $this->minibar, ...$this->kind($this->minibar), 'room_ids' => [$room], 'department_id' => $this->department($property)];

        $first = $this->post('/asset-registry', $form)->assertSessionHasNoErrors()->headers->get('Location');
        $this->post('/asset-registry', $form)->assertRedirect($first);
        $this->assertSame(1, DB::table('assets')->count());

        $this->post('/asset-registry', ['name' => 'Second minibar'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('assets')->count());
    }

    public function test_one_model_registers_to_several_rooms_after_a_preview()
    {
        $property = $this->property('MNL-01');
        $floor = $this->floor($property, '3', 3);
        [$room301, $room302, $room303] = [$this->room($property, $floor, '301'), $this->room($property, $floor, '302'), $this->room($property, $floor, '303')];
        $this->member($property);
        $rooms = ['model_id' => $this->minibar, ...$this->kind($this->minibar), 'room_ids' => [$room303, $room301, $room302, $room301], 'department_id' => $this->department($property)];

        // The first submit saves nothing and shows each room with the tag it will get.
        $this->from('/asset-registry/register')->post('/asset-registry', $rooms)->assertRedirect('/asset-registry/register')
            ->assertSessionHas('preview.rooms', "$room301,$room302,$room303");
        $this->assertSame(0, DB::table('assets')->count());
        $this->get('/asset-registry/register')->assertSeeInOrder(['Not saved yet, check these assets', '3 · 301', 'MNL-01-ENG-MB-0001',
            '3 · 303', 'MNL-01-ENG-MB-0003', 'Register 3 assets']);

        // Confirming a different set of rooms than the preview shows a new preview instead of saving.
        $this->post('/asset-registry', $rooms + ['confirmed' => "$room301,$room302"])->assertSessionHas('preview');
        $this->assertSame(0, DB::table('assets')->count());
        $this->post('/asset-registry', ['serial' => 'SN-1'] + $rooms)
            ->assertSessionHasErrors(['serial' => 'A serial number or old label can only be given when registering to one room.']);

        $this->post('/asset-registry', $rooms + ['confirmed' => "$room301,$room302,$room303"])
            ->assertRedirectContains('/asset-registry/labels?rooms')->assertSessionHas('success', '3 assets registered, MNL-01-ENG-MB-0001 to MNL-01-ENG-MB-0003.');
        $this->assertSame([$room301, $room302, $room303], DB::table('assets')->orderBy('asset_tag')->pluck('location_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(3, DB::table('hams_asset_history')->where('action', 'registered')->count());
    }

    public function test_hams_assets_cannot_be_checked_out()
    {
        $property = $this->property('MNL-01');
        $room = $this->room($property, $this->floor($property, '1', 1), '101');
        $this->asset($property, $room, 'MNL-01-00001');
        $asset = \App\Models\Asset::where('asset_tag', 'MNL-01-00001')->first();

        try {
            $asset->checkOut(User::factory()->create(), User::factory()->superuser()->create());
            $this->fail('A HAMS asset was checked out.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull(DB::table('assets')->where('id', $asset->id)->value('assigned_to'));

        // Assets outside HAMS properties keep Snipe-IT's checkout.
        $other = \App\Models\Asset::factory()->create();
        $this->assertTrue($other->checkOut(User::factory()->create(), User::factory()->superuser()->create()));
    }

    public function test_request_a_model_emails_the_super_admins()
    {
        \Illuminate\Support\Facades\Notification::fake();
        $property = $this->property('MNL-01');
        $this->member($property);
        $this->post('/asset-registry/request-model', ['model' => 'LG 55in Hotel TV'])
            ->assertSessionHasErrors(['model' => 'No Super Admin can receive requests yet. Contact your system administrator.']);

        $superAdmin = User::factory()->create(['email' => 'super@example.test']);
        $superAdmin->groups()->attach(Group::factory()->create(['name' => 'Super Admin', 'permissions' => '{}']));
        $this->get('/asset-registry/request-model')->assertOk()->assertSee('Request a model');
        $this->post('/asset-registry/request-model', ['maker' => 'LG'])->assertSessionHasErrors('model');
        // With two problems, both show, each once beside its field.
        $this->post('/asset-registry/request-model', ['maker' => str_repeat('x', 101), 'details' => str_repeat('x', 1001)])->assertSessionHasErrors(['model', 'maker', 'details']);
        $errors = session('errors');
        $page = $this->get('/asset-registry/request-model')->getContent();
        foreach (['model', 'maker', 'details'] as $field) {
            $this->assertSame(1, substr_count($page, e($errors->first($field))), $field);
        }
        $this->post('/asset-registry/request-model', ['model' => 'LG 55in Hotel TV', 'maker' => 'LG', 'details' => 'Suites'])
            ->assertRedirect('/asset-registry/register')->assertSessionHas('success', 'Your request was sent to the Super Admin.');
        \Illuminate\Support\Facades\Notification::assertSentTo($superAdmin, \App\Notifications\HamsModelRequestNotification::class,
            fn ($notification) => $notification->request['model'] === 'LG 55in Hotel TV' && $notification->property === 'Hotel MNL-01');

        $this->member($property, 'Maintenance Personnel');
        $this->post('/asset-registry/request-model', ['model' => 'X'])->assertForbidden();
    }

    public function test_model_seeder_adds_common_hotel_models_once()
    {
        $this->seed(\Database\Seeders\HamsModelSeeder::class);
        $models = DB::table('models')->count();
        $this->seed(\Database\Seeders\HamsModelSeeder::class);

        $this->assertSame($models, DB::table('models')->count());
        $this->assertDatabaseHas('models', ['name' => 'Samsung 43in Hotel TV',
            'manufacturer_id' => DB::table('manufacturers')->where('name', 'Samsung')->value('id')]);
    }

    public function test_registering_into_another_propertys_room_is_logged()
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $property = $this->property('MNL-01');
        $theirs = $this->property('CEB-01');
        $theirRoom = $this->room($theirs, $this->floor($theirs, '1', 1), '101');
        $admin = $this->member($property);
        $valid = ['model_id' => $this->television, ...$this->kind($this->television), 'department_id' => $this->department($property)];

        $this->post('/asset-registry', ['room_ids' => [999999]] + $valid)->assertSessionHasErrors('room_ids');
        $this->assertCount(0, $securityLog->getRecords());
        $this->post('/asset-registry', ['room_ids' => [$theirRoom]] + $valid)->assertSessionHasErrors('room_ids');
        $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Blocked cross-property request'
            && $record->context['user_id'] === $admin->id && $record->context['method'] === 'POST'
            && $record->context['model'] === Location::class && $record->context['ids'] === [$theirRoom]));
        $this->assertCount(1, $securityLog->getRecords());
    }

    public function test_room_assets_page_lists_only_assets_inside_rooms()
    {
        $property = $this->property('MNL-01');
        $floor = $this->floor($property, '3', 3);
        $room301 = $this->room($property, $floor, '301');
        $room302 = $this->room($property, $floor, '302');
        $this->asset($property, $room301, 'MNL-0001');
        $this->asset($property, $room302, 'MNL-0002');
        $this->asset($property, null, 'MNL-0003');
        $this->member($property, 'Staff');

        $html = $this->get('/room-assets')->assertOk()->assertSee('Room assets')->assertSee('2 assets')
            ->assertSee(route('hams.assets.rooms'), false)->getContent();
        $this->assertStringNotContainsString('MNL-0003', $html);
        $this->get('/room-assets?room='.$room301)->assertSee('1 asset')->assertSee('MNL-0001')->assertDontSee('MNL-0002');
        $this->get('/asset-registry')->assertForbidden();
        $this->actingAs(User::factory()->superuser()->create());
        $this->get('/room-assets')->assertForbidden();
    }

    public function test_other_properties_are_never_shown_or_confirmed()
    {
        $mine = $this->property('MNL-01');
        $theirs = $this->property('CEB-01');
        $myRoom = $this->room($mine, $this->floor($mine, 'Ground', 0), '101');
        $theirFloor = $this->floor($theirs, 'Secret floor', 0);
        $theirRoom = $this->room($theirs, $theirFloor, '777');
        $this->asset($mine, $myRoom, 'MNL-0001');
        $this->asset($theirs, $theirRoom, 'CEB-0001');
        $this->member($mine);

        $this->get('/asset-registry')->assertSee('MNL-0001')->assertDontSee('CEB-0001')
            ->assertDontSee('Secret floor')->assertDontSee('777');
        foreach (['?floor='.$theirFloor, '?room='.$theirRoom, '?q=CEB', '?room=999999'] as $query) {
            $this->get('/asset-registry'.$query)->assertOk()->assertSee('No assets found')->assertDontSee('CEB-0001');
        }
    }

    public function test_filtering_by_another_propertys_floor_or_room_is_logged()
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $mine = $this->property('MNL-01');
        $theirs = $this->property('CEB-01');
        $myFloor = $this->floor($mine, 'Ground', 0);
        $myRoom = $this->room($mine, $myFloor, '101');
        $theirFloor = $this->floor($theirs, '1', 1);
        $theirRoom = $this->room($theirs, $theirFloor, '777');
        $logged = fn (User $user, int $id) => $securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Blocked cross-property request'
            && $record->context['user_id'] === $user->id && $record->context['model'] === Location::class && $record->context['ids'] === [$id]);

        $admin = $this->member($mine);
        $this->get("/asset-registry?floor=$myFloor&room=$myRoom")->assertOk();
        $this->get('/asset-registry?floor=999999&room=999999')->assertOk();
        $this->assertCount(0, $securityLog->getRecords());
        $this->get("/asset-registry?floor=$theirFloor")->assertOk();
        $this->get("/asset-registry?room=$theirRoom")->assertOk();
        $this->assertTrue($logged($admin, $theirFloor));
        $this->assertTrue($logged($admin, $theirRoom));

        $staff = $this->member($mine, 'Staff');
        $this->get("/room-assets?room=$theirRoom")->assertOk();
        $this->assertTrue($logged($staff, $theirRoom));
        $this->assertCount(3, $securityLog->getRecords());
    }

    public function test_two_thousand_assets_across_two_properties()
    {
        foreach (['MNL-01', 'CEB-01'] as $code) {
            $property = $this->property($code);
            $rooms = [];
            $floor = $this->floor($property, '1', 1);
            foreach (range(101, 140) as $number) {
                $rooms[] = $this->room($property, $floor, (string) $number);
            }
            foreach (array_chunk(range(1, 1000), 250) as $chunk) {
                DB::table('assets')->insert(array_map(fn ($n) => [
                    'asset_tag' => $code.'-'.str_pad($n, 5, '0', STR_PAD_LEFT), 'company_id' => $property,
                    'location_id' => $rooms[$n % 40], 'model_id' => $n % 3 ? $this->television : $this->minibar,
                    'status_id' => $n % 20 ? $this->ready : $this->retired, 'created_at' => now(),
                ], $chunk));
            }
        }
        $this->member($property);

        $this->get('/asset-registry')->assertOk()->assertSee('950 assets')->assertDontSee('MNL-01-');
        // Tags 00900 to 00999 contain "-009"; 5 of those 100 are retired.
        $response = $this->get('/asset-registry?q=ceb-01-009&floor='.$floor)->assertOk()->assertSee('95 assets');
        $this->assertStringContainsString('floor='.$floor, $response->viewData('assets')->nextPageUrl());
        $this->assertSame(['CEB-01-00001', 'CEB-01-00041', 'CEB-01-00081'], array_slice($this->tags(), 0, 3));
    }
}
