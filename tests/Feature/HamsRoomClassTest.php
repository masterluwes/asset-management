<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Room classes, what each holds, and registering a class's models in all its rooms at once (TI2-183). */
class HamsRoomClassTest extends TestCase
{
    private int $property;

    private int $aircon;

    private int $television;

    private int $department;

    /** @var array<string, int> floor name => id */
    private array $floors = [];

    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use']);
        $this->aircon = AssetModel::factory()->create(['name' => 'Daikin Split', 'fieldset_id' => null,
            'category_id' => Category::factory()->create(['name' => 'Air conditioner', 'category_type' => 'asset', 'hams_code' => 'AC'])->id])->id;
        $this->television = AssetModel::factory()->create(['name' => 'Hotel TV', 'fieldset_id' => null,
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset', 'hams_code' => 'TV'])->id])->id;
        $this->property = $this->property('HBR');
        $this->department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        foreach (['2' => 2, '3' => 3, '4' => 4] as $name => $order) {
            $this->floors[$name] = DB::table('locations')->insertGetId(['name' => $name, 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => $order]);
        }
        $this->member();
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    private function member(string $role = 'Property Admin', string $permissions = '{}', ?int $property = null): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => $permissions]);
        $user->groups()->attach(Group::firstOrCreate(['name' => $role], ['permissions' => '{}']));
        $user->companies()->attach($property ?? $this->property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function roomClass(string $name, array $holds = [], ?int $property = null): int
    {
        $id = DB::table('hams_room_classes')->insertGetId(['company_id' => $property ?? $this->property, 'name' => $name]);
        foreach ($holds as $model => $quantity) {
            DB::table('hams_room_class_items')->insert(['room_class_id' => $id, 'model_id' => $model, 'quantity' => $quantity]);
        }

        return $id;
    }

    private function room(string $floor, string $number, ?int $class): int
    {
        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $this->property, 'parent_id' => $this->floors[$floor],
            'hams_type' => 'room', 'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => 'guest_room', 'hams_room_class_id' => $class]);
    }

    private function fill(array $rooms, array $extra = [])
    {
        return $this->post('/asset-registry/register-by-room-class', $extra + ['rooms' => $rooms,
            'departments' => DB::table('categories')->pluck('id')->mapWithKeys(fn ($type) => [$type => $this->department])->all()]);
    }

    public function test_room_classes_start_from_the_usual_list_and_hold_models()
    {
        $this->get('/floors-and-rooms')->assertOk()->assertSee('/floors-and-rooms/room-classes');
        $this->get('/floors-and-rooms/room-classes')->assertOk()->assertSee(['No room types yet', 'Standard, Executive, 1-bedroom, 2-bedroom']);
        $this->post('/floors-and-rooms/room-classes/starter')->assertSessionHas('success', fn ($message) => str_starts_with($message, '4 room types added. Not in the shared asset list yet, so left out: '));
        $this->post('/floors-and-rooms/room-classes/starter')->assertSessionHas('success', 'All the usual room types are already here.');

        $this->post('/floors-and-rooms/room-classes', ['name' => ' Junior  suite '])->assertSessionHas('success', 'Room type Junior suite added.');
        $this->post('/floors-and-rooms/room-classes', ['name' => 'executive'])->assertSessionHasErrors(['name' => 'This property already has a room type with this name.']);
        $executive = (int) DB::table('hams_room_classes')->where('name', 'Executive')->value('id');
        $this->get('/floors-and-rooms/room-classes');
        // A taken name on rename is shown beside that class's rename field, not on the Add field.
        $this->patch("/floors-and-rooms/room-classes/$executive", ['name' => 'Standard', 'renaming' => $executive])->assertSessionHasErrorsIn('rename', 'name');
        $this->get('/floors-and-rooms/room-classes')->assertSee(['value="Standard"  aria-invalid="true"', 'This property already has a room type with this name.'], false)->assertDontSee('value=""  aria-invalid="true"', false)
            ->assertSee('<dialog id="rename-class-'.$executive.'"', false)->assertSeeInOrder(['id="rename-class-'.$executive.'"', ' data-open '], false);
        $this->patch("/floors-and-rooms/room-classes/$executive", ['name' => 'Executive king'])->assertSessionHas('success', 'Room type saved as Executive king.');

        $this->post("/floors-and-rooms/room-classes/$executive/items", ['model_id' => $this->aircon, 'quantity' => 1])
            ->assertSessionHas('success', 'Each Executive king room now holds 1 × Daikin Split.');
        $this->post("/floors-and-rooms/room-classes/$executive/items", ['model_id' => $this->aircon, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post("/floors-and-rooms/room-classes/$executive/items", ['model_id' => $this->television, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, (int) DB::table('hams_room_class_items')->where('room_class_id', $executive)->where('model_id', $this->aircon)->value('quantity'));
        $this->get('/floors-and-rooms/room-classes')->assertSeeInOrder(['Executive king', '3 assets', 'in each room']);

        $this->post("/floors-and-rooms/room-classes/$executive/items", ['model_id' => $this->aircon, 'quantity' => 21, 'item_class' => $executive])->assertSessionHasErrors('quantity');
        // The model and quantity typed come back to the form.
        $this->get("/floors-and-rooms/room-classes/$executive/edit")->assertSee(['value="'.$this->aircon.'" selected', 'value="21"'], false);
        $this->post("/floors-and-rooms/room-classes/$executive/items", ['model_id' => 99999999, 'quantity' => 1])->assertSessionHasErrors('model_id');
        $this->post("/floors-and-rooms/room-classes/$executive/items", ['model_id' => $this->aircon, 'quantity' => 0])
            ->assertSessionHas('success', 'Daikin Split taken off Executive king.');
        $this->assertSame(1, DB::table('hams_room_class_items')->where('room_class_id', $executive)->count());

        // A class no room uses can be removed; one in use cannot.
        $this->room('2', '201', $executive);
        $this->delete("/floors-and-rooms/room-classes/$executive")->assertSessionHasErrors(['class' => 'Rooms still use Executive king. Give those rooms another type first.']);
        $junior = (int) DB::table('hams_room_classes')->where('name', 'Junior suite')->value('id');
        $this->post("/floors-and-rooms/room-classes/$junior/items", ['model_id' => $this->aircon, 'quantity' => 1]);
        // Removing asks first, and only where no room uses the class.
        $this->get('/floors-and-rooms/room-classes')->assertSee('Remove Junior suite and its list of models? This cannot be undone.')->assertDontSee('Remove Executive king and its list');
        $this->delete("/floors-and-rooms/room-classes/$junior")->assertSessionHas('success', 'Junior suite removed.');
        $this->assertDatabaseMissing('hams_room_classes', ['id' => $junior]);
        $this->assertDatabaseMissing('hams_room_class_items', ['room_class_id' => $junior]);
        $this->assertDatabaseHas('hams_room_classes', ['id' => $executive]);
    }

    public function test_only_the_property_admin_manages_their_own_room_classes()
    {
        $theirs = $this->roomClass('Standard', [], $this->property('MNL'));
        $this->patch("/floors-and-rooms/room-classes/$theirs", ['name' => 'Mine now'])->assertNotFound();
        $this->post("/floors-and-rooms/room-classes/$theirs/items", ['model_id' => $this->aircon, 'quantity' => 1])->assertNotFound();
        $this->get('/floors-and-rooms/room-classes')->assertDontSee('Mine now');

        $this->member('Staff', '{"assets.edit":"1"}');
        $this->get('/floors-and-rooms/room-classes')->assertForbidden();
        $this->post('/floors-and-rooms/room-classes', ['name' => 'Suite'])->assertForbidden();
        $this->assertDatabaseMissing('hams_room_classes', ['name' => 'Suite']);
    }

    public function test_rooms_get_a_class_when_added_or_edited()
    {
        $standard = $this->roomClass('Standard');
        $executive = $this->roomClass('Executive');
        $theirs = $this->roomClass('Theirs', [], $this->property('MNL'));

        $this->post('/floors-and-rooms/rooms', ['floor_id' => $this->floors['2'], 'number' => '201', 'type' => 'guest_room', 'room_class_id' => $standard])->assertSessionHasNoErrors();
        $this->post('/floors-and-rooms/rooms', ['floor_id' => $this->floors['2'], 'number' => '202', 'type' => 'guest_room', 'room_class_id' => $theirs])->assertSessionHasErrors('room_class_id');
        $this->post('/floors-and-rooms/rooms/range', ['floor_id' => $this->floors['3'], 'from' => 301, 'to' => 303, 'type' => 'guest_room', 'room_class_id' => $executive])
            ->assertSee('Executive');
        $this->post('/floors-and-rooms/rooms/range', ['floor_id' => $this->floors['3'], 'from' => 301, 'to' => 303, 'type' => 'guest_room', 'room_class_id' => $executive, 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('locations')->where('hams_room_class_id', $executive)->count());
        $this->assertDatabaseHas('locations', ['hams_room_number' => '201', 'hams_room_class_id' => $standard]);

        $room = (int) DB::table('locations')->where('hams_room_number', '201')->value('id');
        $this->patch("/floors-and-rooms/rooms/$room", ['name' => '', 'status' => 'in_service', 'room_class_id' => $executive])->assertRedirectContains('/rooms/change-type');
        $this->assertDatabaseHas('locations', ['id' => $room, 'hams_room_class_id' => $standard]);
        $this->post('/floors-and-rooms/rooms/type', ['confirmed' => 1, 'rooms' => [$room], 'bulk_type' => $executive])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $room, 'hams_room_class_id' => $executive]);
        $history = DB::table('hams_location_history')->where('location_id', $room)->orderByDesc('id')->first();
        $this->assertSame('Room class changed', $history->action);
        // A save without the class field keeps the room's class.
        $this->patch("/floors-and-rooms/rooms/$room", ['name' => '', 'status' => 'out_of_service'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $room, 'hams_room_class_id' => $executive, 'hams_out_of_service' => 1]);
        $this->get('/floors-and-rooms')->assertSee('Executive');
    }

    public function test_rooms_are_filled_with_what_their_room_type_says_and_never_twice()
    {
        $executive = $this->roomClass('Executive', [$this->aircon => 1, $this->television => 2]);
        [$first, $second] = [$this->room('2', '201', $executive), $this->room('4', '401', $executive)];
        $this->get('/asset-registry/register-by-room-class')->assertOk()->assertSee(['Register 6 assets', '3 assets in each room']);
        $this->fill([$first], ['purchase_date' => ''])->assertRedirect('/asset-registry/labels')->assertSessionHas('success', '3 assets registered in 1 room.');
        $this->fill([$first, $second])->assertSessionHas('success', '3 assets registered in 1 room.');
        $this->fill([$first, $second])->assertSessionHas('success', 'Nothing left to register in those rooms.');
        $this->assertSame(6, DB::table('assets')->count());
        $this->assertDatabaseHas('assets', ['asset_tag' => 'HBR-ENG-TV-0004', 'location_id' => $second, 'purchase_date' => null]);
        // A room with a retired asset is listed, but not ticked.
        $retired = DB::table('status_labels')->insertGetId(['name' => 'Retired', 'archived' => 1, 'deployable' => 0, 'pending' => 0]);
        DB::table('assets')->where('asset_tag', 'HBR-ENG-TV-0001')->update(['status_id' => $retired]);
        $page = $this->get('/asset-registry/register-by-room-class')->assertSee('Asset retired or moved')->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="rooms\[\]" value="'.$first.'"\s+checked/', $page);
    }

    public function test_filling_rooms_is_only_for_the_propertys_own_rooms_and_people_with_the_right()
    {
        $executive = $this->roomClass('Executive', [$this->aircon => 1]);
        $room = $this->room('2', '201', $executive);
        $this->fill([])->assertSessionHasErrors('rooms');
        $this->member('Property Admin', '{}', $this->property('MNL'));
        $this->fill([$room]);
        $this->member('Staff');
        $this->get('/asset-registry/register-by-room-class')->assertForbidden();
        $this->fill([$room])->assertForbidden();
        $this->get('/asset-registry/labels')->assertForbidden();
        $this->assertSame(0, DB::table('assets')->count());
        $this->member('Staff', '{"assets.edit":"1"}');
        $this->postJson('/asset-registry/register-by-room-class', ['rooms' => [$room]])->assertOk()->assertJson(['assets' => 1, 'rooms' => 1, 'left' => []]);
    }

    public function test_labels_show_name_room_tag_and_qr_and_only_the_propertys_own()
    {
        $room = $this->room('2', '201', $this->roomClass('Executive', [$this->television => 1]));
        $this->fill([$room]);
        $asset = (int) DB::table('assets')->value('id');
        $this->get('/asset-registry/labels')->assertOk()->assertSee(['1 label', 'Not printed']);
        $this->get('/asset-registry/labels/print?floor='.$this->floors['2'])->assertOk()->assertSee(['Room 201', 'HBR-ENG-TV-0001', '<svg'], false);
        $other = $this->property('MNL');
        $this->member('Property Admin', '{}', $other);
        $this->get('/asset-registry/labels/print?ids[]='.$asset)->assertNotFound();
        $this->postJson('/asset-registry/labels/printed', ['ids' => [$asset]]);
        $this->assertDatabaseHas('assets', ['id' => $asset, 'hams_label_printed_at' => null]);
        $this->member();
        $this->postJson('/asset-registry/labels/printed', ['ids' => [$asset]])->assertNoContent();
        $this->get('/asset-registry/labels')->assertSee('Printed today');
    }
}
