<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Database\Seeders\HamsModelSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** One room's page, "This room has none", changing a room type, several floors, and a property's own asset types. */
class HamsRoomContentsTest extends TestCase
{
    private int $property;

    private int $other;

    private int $floor;

    private int $status;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->property, $this->other] = [$this->property('HBR'), $this->property('MNL')];
        $this->floor = DB::table('locations')->insertGetId(['name' => 'Floor 2', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 2]);
        $this->status = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->seed(HamsModelSeeder::class);
        $this->member();
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    private function member(string $role = 'Property Admin', ?int $property = null): void
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $role], ['permissions' => '{}']));
        if ($role !== 'Super Admin') {
            $user->companies()->attach($property ?? $this->property);
        }
        $this->flushSession();
        $this->actingAs($user);
    }

    private function category(string $name): int
    {
        return (int) DB::table('categories')->where('name', $name)->whereNull('deleted_at')->value('id');
    }

    /** @param  array<string, int>  $holds  asset type => quantity */
    private function type(string $name, array $holds, ?int $property = null): int
    {
        $id = DB::table('hams_room_classes')->insertGetId(['company_id' => $property ?? $this->property, 'name' => $name]);
        foreach ($holds as $type => $quantity) {
            DB::table('hams_room_class_items')->insert(['room_class_id' => $id, 'quantity' => $quantity, 'hams_area' => DB::table('categories')->where('name', $type)->value('hams_area'),
                'model_id' => DB::table('models')->where('category_id', $this->category($type))->value('id')]);
        }

        return $id;
    }

    private function room(string $number, ?int $type, ?int $property = null): int
    {
        $floor = $property ? DB::table('locations')->insertGetId(['name' => 'Floor of '.$number, 'company_id' => $property, 'hams_type' => 'floor']) : $this->floor;

        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $property ?? $this->property, 'parent_id' => $floor, 'hams_type' => 'room',
            'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => 'guest_room', 'hams_room_class_id' => $type]);
    }

    private function asset(int $room, string $type, string $tag): int
    {
        return DB::table('assets')->insertGetId(['asset_tag' => $tag, 'status_id' => $this->status, 'company_id' => $this->property, 'location_id' => $room,
            'model_id' => DB::table('models')->where('category_id', $this->category($type))->value('id'), 'created_at' => now()]);
    }

    public function test_a_room_shows_its_assets_what_is_extra_and_what_can_be_added()
    {
        $room = $this->room('309', $this->type('Executive', ['Sofa' => 1, 'Shower' => 1, 'Water heater' => 1]));
        foreach (['Sofa', 'Sofa', 'Shower'] as $i => $type) {
            $this->asset($room, $type, 'HBR-'.$i);
        }
        $this->get("/floors-and-rooms/rooms/$room")->assertOk()
            ->assertSeeInOrder(['Room 309', 'Executive', 'Floor 2', 'Never inspected', '2 usual assets added, 1 extra, 1 to add',
                'Bedroom and living', 'Sofa 1 of 2', 'Sofa 2 of 2', 'Extra in this room', 'Bathroom', 'Shower', 'Water heater', 'This room has none']);
        $this->get('/floors-and-rooms')->assertSee('1 to add, 1 extra')->assertDontSee('missing');
        foreach (['Staff', 'Maintenance Personnel'] as $role) {
            $this->member($role);
            $this->get("/floors-and-rooms/rooms/$room")->assertOk()->assertSee('Sofa 1 of 2')->assertDontSee('This room has none')->assertDontSee('Edit room');
        }
        $this->member('Property Admin', $this->other);
        $this->get("/floors-and-rooms/rooms/$room")->assertNotFound();
    }

    public function test_this_room_has_none_stops_offering_an_asset_and_can_be_undone()
    {
        $room = $this->room('309', $this->type('Executive', ['Bedside lamp' => 2, 'Bathtub' => 1]));
        $this->asset($room, 'Bedside lamp', 'HBR-1');
        $mark = fn (string $type, ?string $area) => $this->post("/floors-and-rooms/rooms/$room/none", ['type' => $this->category($type), 'area' => $area]);

        $mark('Bedside lamp', 'bedroom')->assertSessionHas('success', 'Bedside lamp marked as not in this room.');
        $this->assertDatabaseHas('hams_room_none', ['room_id' => $room, 'quantity' => 1, 'area' => 'bedroom']);
        $this->get("/floors-and-rooms/rooms/$room")->assertSee('1 usual asset added, 1 to add')->assertSee('Not in this room');
        // Nothing is left to mark, and an asset the room type does not have cannot be marked.
        $mark('Bedside lamp', 'bedroom')->assertSessionHasErrors('type');
        $mark('Sofa', 'bedroom')->assertSessionHasErrors('type');

        $id = DB::table('hams_room_none')->value('id');
        $this->member('Staff');
        $mark('Bathtub', 'bathroom')->assertForbidden();
        $this->delete("/floors-and-rooms/rooms/$room/none/$id")->assertForbidden();
        $this->member('Property Admin', $this->other);
        $mark('Bathtub', 'bathroom')->assertNotFound();
        $this->delete("/floors-and-rooms/rooms/$room/none/$id")->assertNotFound();
        $this->member();
        $this->delete("/floors-and-rooms/rooms/$room/none/$id")->assertSessionHas('success');
        $this->assertDatabaseCount('hams_room_none', 0);
        $this->assertSame(['Marked as not in this room', 'Mark removed'], DB::table('hams_location_history')->orderBy('id')->pluck('action')->all());
    }

    public function test_changing_a_room_type_shows_a_preview_and_keeps_every_asset()
    {
        $standard = $this->type('Standard', ['Bidet' => 1, 'Desk' => 1]);
        $executive = $this->type('Executive', ['Bidet' => 1, 'Sofa' => 1]);
        $room = $this->room('401', $standard);
        $this->asset($room, 'Desk', 'HBR-1');
        $this->post("/floors-and-rooms/rooms/$room/none", ['type' => $this->category('Bidet'), 'area' => 'bathroom']);
        $mark = DB::table('hams_room_none')->value('id');

        $save = ['name' => 'Corner', 'status' => 'in_service', 'type' => 'guest_room', 'room_class_id' => $executive];
        $preview = $this->patch("/floors-and-rooms/rooms/$room", $save)->assertRedirect();
        // The name is saved; the type waits for the preview.
        $this->assertDatabaseHas('locations', ['id' => $room, 'name' => 'Corner', 'hams_room_class_id' => $standard]);
        $this->get($preview->headers->get('Location'))->assertOk()->assertSeeInOrder(['Change Room 401 from Standard to Executive', 'No asset is added, moved or retired',
            'You can add after the change', 'Sofa', 'Not usual in Executive rooms', 'Desk', 'This room has none', 'Bidet']);

        $this->post('/floors-and-rooms/rooms/type', ['confirmed' => 1, 'bulk_type' => $executive, 'rooms' => [$room], 'keep' => [$mark]])->assertRedirect("/floors-and-rooms/rooms/$room");
        $this->assertDatabaseHas('locations', ['id' => $room, 'hams_room_class_id' => $executive]);
        $this->assertDatabaseHas('hams_room_none', ['id' => $mark]);
        $this->assertSame([$room], DB::table('assets')->pluck('location_id')->map(fn ($id) => (int) $id)->all());
        // Without the tick, the mark goes.
        $this->post('/floors-and-rooms/rooms/type', ['confirmed' => 1, 'bulk_type' => $standard, 'rooms' => [$room]]);
        $this->assertDatabaseCount('hams_room_none', 0);

        $this->member('Property Admin', $this->other);
        $this->get("/floors-and-rooms/rooms/change-type?rooms[]=$room&type=$executive")->assertNotFound();
        $this->get("/floors-and-rooms/rooms/change-type?rooms[]=$room&type=".$this->type('Theirs', [], $this->other))->assertNotFound();
        $this->member('Staff');
        $this->get("/floors-and-rooms/rooms/change-type?rooms[]=$room&type=$executive")->assertForbidden();
    }

    public function test_several_floors_are_added_at_once()
    {
        $this->post('/floors-and-rooms/floors/several', ['first' => 2, 'last' => 5])->assertSessionHas('success', '3 floors added. 1 was already here.');
        $this->assertSame(['Floor 2', 'Floor 3', 'Floor 4', 'Floor 5'], DB::table('locations')->where('hams_type', 'floor')->orderBy('hams_sort_order')->pluck('name')->all());
        $this->post('/floors-and-rooms/floors/several', ['first' => 5, 'last' => 2])->assertSessionHasErrors('last');
        $this->post('/floors-and-rooms/floors/several', ['first' => 1, 'last' => 500])->assertSessionHasErrors('last');
        $this->member('Staff');
        $this->post('/floors-and-rooms/floors/several', ['first' => 8, 'last' => 9])->assertForbidden();
    }

    public function test_the_contents_of_a_room_type_are_saved_as_one_list()
    {
        $type = $this->type('Executive', ['Desk' => 1]);
        $room = $this->room('401', $type);
        $this->asset($room, 'Desk', 'HBR-1');
        $model = fn (string $name) => DB::table('models')->where('category_id', $this->category($name))->value('id');
        $this->get("/floors-and-rooms/room-classes/$type/edit")->assertOk()->assertSeeInOrder(['Executive', 'Entrance and safety', 'Door lock', 'Bathroom', 'Toilet', 'With kitchen']);
        $save = fn (array $rows) => $this->put("/floors-and-rooms/room-classes/$type/contents", ['rows' => $rows]);
        $save([['on' => 1, 'model_id' => $model('Sofa'), 'area' => 'bedroom', 'quantity' => 2], ['model_id' => $model('Desk'), 'area' => 'bedroom', 'quantity' => 1],
            ['on' => 1, 'model_id' => $model('Television'), 'area' => 'kitchen', 'quantity' => 1]])->assertSessionHas('success', 'Executive now holds 3 assets.');
        $this->assertEqualsCanonicalizing([[$model('Sofa'), 2], [$model('Television'), 1]], DB::table('hams_room_class_items')->get()->map(fn ($row) => [$row->model_id, (int) $row->quantity])->all());
        $this->assertDatabaseHas('assets', ['asset_tag' => 'HBR-1', 'location_id' => $room, 'deleted_at' => null]);
        $save([['on' => 1, 'model_id' => $model('Sofa'), 'quantity' => 21]])->assertSessionHasErrors('rows.0.quantity');
        $this->member('Property Admin', $this->other);
        $save([])->assertNotFound();
        $this->member('Staff');
        $save([])->assertForbidden();
    }

    public function test_a_propertys_own_asset_type_is_never_shown_or_mentioned_to_another()
    {
        $department = fn (int $property) => DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $property, 'created_at' => now()]);
        [$mine, $theirs] = [$department($this->property), $department($this->other)];
        $add = fn (int $department, array $fields = []) => $this->post('/floors-and-rooms/asset-list', $fields + ['own_name' => 'Sauna bench', 'own_area' => 'bathroom', 'own_department' => $department, 'own_code' => 'sbn']);
        $add($mine, ['own_name' => 'bathtub'])->assertSessionHasErrors(['own_name' => 'bathtub is already on your list.']);
        $add($mine, ['own_name' => ['a list']])->assertSessionHasErrors('own_name');
        $add($mine, ['own_code' => 'TV'])->assertSessionHasErrors('own_code');
        $add($theirs)->assertSessionHasErrors('own_department');
        $add($mine)->assertSessionHas('success', 'Sauna bench added to your list.');
        $sauna = $this->category('Sauna bench');
        $model = DB::table('models')->where('category_id', $sauna)->value('id');
        $this->get('/floors-and-rooms/asset-list')->assertSee('Sauna bench');
        $this->get('/asset-registry/register')->assertSee('Sauna bench');
        $this->get('/asset-registry')->assertSee('Sauna bench');
        $room = $this->room('501', null);
        $register = fn (int $department, int $room) => $this->post('/asset-registry', ['category_id' => $sauna, 'model_id' => $model, 'department_id' => $department, 'room_ids' => [$room], 'purchase_date' => '2026-01-10']);

        $this->member('Property Admin', $this->other);
        foreach (['/floors-and-rooms/asset-list', '/asset-registry/register', '/asset-registry', '/asset-registry/register-by-room-class'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('Sauna bench');
        }
        $theirRoom = $this->room('9', null, $this->other);
        $register($theirs, $theirRoom)->assertSessionHasErrors(['category_id', 'model_id']);
        $type = $this->type('Suite', [], $this->other);
        $this->post("/floors-and-rooms/room-classes/$type/items", ['model_id' => $model, 'quantity' => 1])->assertSessionHasErrors('model_id');
        $this->put("/floors-and-rooms/room-classes/$type/contents", ['rows' => [['on' => 1, 'model_id' => $model, 'quantity' => 1]]])->assertSessionHasErrors();
        $this->patch('/floors-and-rooms/asset-list', ['departments' => [$sauna => $theirs]])->assertNotFound();
        $this->delete("/floors-and-rooms/asset-list/$sauna")->assertNotFound();
        // The same name and code are free here, and nobody is told that they are in use elsewhere.
        $add($theirs)->assertSessionHasNoErrors();
        // Snipe-IT's own pages for models and categories stay closed to properties.
        foreach (['/models', '/categories', '/api/v1/models/selectlist', '/api/v1/categories/asset/selectlist'] as $page) {
            $this->assertContains($this->get($page)->getStatusCode(), [302, 401, 403]);
        }

        $this->member();
        $register($mine, $room)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['asset_tag' => 'HBR-ENG-SBN-0001', 'company_id' => $this->property]);
        $this->delete("/floors-and-rooms/asset-list/$sauna")->assertSessionHasErrors('type');
        $this->member('Staff');
        $this->get('/floors-and-rooms/asset-list')->assertForbidden();
        $add($mine, ['own_name' => 'Sauna', 'own_code' => 'SAU'])->assertForbidden();
        // The shared list never shows them, and a shared code must be free everywhere.
        $this->member('Super Admin');
        $this->get('/asset-types')->assertOk()->assertDontSee('Sauna bench');
        $this->post('/asset-types', ['type_id' => 'new', 'name' => 'Jacket press', 'code' => 'SBN', 'model' => 'Press'])->assertSessionHasErrors('code');
    }

    public function test_each_asset_type_has_a_department_the_property_can_change()
    {
        [$engineering, $it] = array_map(fn ($row) => DB::table('departments')->insertGetId($row + ['company_id' => $this->property, 'created_at' => now()]),
            [['name' => 'Engineering', 'hams_code' => 'ENG'], ['name' => 'IT', 'hams_code' => 'IT']]);
        $of = fn (string $type) => \App\Helpers\HamsCatalog::departments($this->property)[$this->category($type)]->id ?? null;
        // The usual one, when the property has it; housekeeping is not set up here, so it must be chosen.
        $this->assertSame([$it, $engineering, null], [$of('Television'), $of('Toilet'), $of('Sofa')]);
        $this->patch('/floors-and-rooms/asset-list', ['departments' => [$this->category('Sofa') => $engineering, $this->category('Toilet') => $engineering]])->assertSessionHas('success');
        $this->assertSame($engineering, $of('Sofa'));
        $this->assertDatabaseCount('hams_type_departments', 1);
    }

    public function test_the_super_admin_adds_asset_types_and_models_to_the_shared_list()
    {
        $this->get('/asset-types/create')->assertForbidden();
        $this->member('Super Admin');
        $this->get('/asset-types/create')->assertOk()->assertSee('A new asset type');
        $this->post('/asset-types', ['type_id' => 'new', 'name' => 'Air purifier', 'code' => 'air', 'area' => 'bedroom', 'model' => 'Sharp FP-J30', 'maker' => 'Sharp'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('categories', ['name' => 'Air purifier', 'hams_code' => 'AIR', 'hams_area' => 'bedroom', 'hams_company_id' => null, 'category_type' => 'asset']);
        $this->post('/asset-types', ['type_id' => 'new', 'name' => 'air purifier', 'code' => 'TV', 'model' => 'X'])
            ->assertSessionHasErrors(['name' => 'This asset type is already on the list.', 'code' => 'Another asset type already has this code.']);
        $television = $this->category('Television');
        $this->post('/asset-types', ['type_id' => (string) $television, 'model' => 'LG 55in Hotel TV'])->assertSessionHasNoErrors();
        $this->post('/asset-types', ['type_id' => (string) $television, 'model' => 'lg 55in hotel tv'])->assertSessionHasErrors('model');
        $model = DB::table('models')->where('name', 'LG 55in Hotel TV')->value('id');
        $this->delete("/asset-types/models/$model")->assertSessionHasNoErrors();
        $this->assertSoftDeleted('models', ['id' => $model]);
        $used = $this->asset($this->room('1', null), 'Sofa', 'HBR-9');
        $this->delete('/asset-types/models/'.DB::table('assets')->where('id', $used)->value('model_id'))->assertSessionHasErrors('model');
    }

    public function test_add_on_a_room_opens_the_register_form_with_the_room_and_asset_chosen()
    {
        $department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        $room = $this->room('309', null);
        $model = DB::table('models')->where('category_id', $this->category('Shower'))->value('id');
        $page = $this->get("/asset-registry/register?room=$room&model=$model&area=bathroom")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="room_ids\[\]" value="'.$room.'"\s+checked/', $page);
        $this->assertMatchesRegularExpression('/<option value="'.$model.'"[^>]*selected/', $page);
        $this->assertMatchesRegularExpression('/<option value="'.$department.'"[^>]*selected/', $page);
        $this->assertStringNotContainsString('checked', substr($this->get('/asset-registry/register')->getContent(), 0));
    }
}
