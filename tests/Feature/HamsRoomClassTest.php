<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\CustomFieldset;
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

    private function register(int $class, array $extra = [])
    {
        return $this->from('/asset-registry/register-by-room-class?class='.$class)->post('/asset-registry/register-by-room-class', $extra + [
            'room_class_id' => $class, 'floor_ids' => array_values($this->floors), 'department_id' => $this->department, 'purchase_date' => '2026-03-15',
        ]);
    }

    /** Shows the preview and returns the value that confirms exactly what it showed. */
    private function preview(int $class, array $extra = []): string
    {
        $this->register($class, $extra)->assertSessionHas('classPreview');

        return session('classPreview.token');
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

    public function test_registering_by_room_class_ticks_floors_with_rooms_and_previews_every_tag()
    {
        $executive = $this->roomClass('Executive', [$this->aircon => 1, $this->television => 1]);
        $standard = $this->roomClass('Standard', [$this->television => 1]);
        $this->room('2', '201', $executive);
        $this->room('2', '202', $executive);
        $this->room('2', '203', $standard);
        $this->room('4', '401', $executive);

        $this->get('/asset-registry/register')->assertSee('Register by room type');
        $page = $this->get('/asset-registry/register-by-room-class?class='.$executive)->assertOk()
            ->assertSee(['1 × Daikin Split', '1 × Hotel TV', '2 · 2 rooms', '3 · no rooms', '4 · 1 room'])->getContent();
        $this->assertMatchesRegularExpression('/value="'.$this->floors['2'].'"\s+checked/', $page);
        $this->assertMatchesRegularExpression('/value="'.$this->floors['3'].'" disabled/', $page);

        $token = $this->preview($executive, ['supplier' => 'Carrier PH']);
        $this->assertSame(0, DB::table('assets')->count());
        $this->get('/asset-registry/register-by-room-class?class='.$executive)
            ->assertSeeInOrder(['2', '201', 'HBR-ENG-AC-0001', 'HBR-ENG-TV-0001', '202', 'HBR-ENG-AC-0002', 'HBR-ENG-TV-0002', '4', '401', 'HBR-ENG-AC-0003', 'HBR-ENG-TV-0003'])
            ->assertSee('Register 6 assets in 3 rooms');

        $this->register($executive, ['supplier' => 'Carrier PH', 'confirmed' => $token])
            ->assertRedirect('/asset-registry')->assertSessionHas('success', '6 assets registered in 3 rooms.');
        $this->assertSame(6, DB::table('assets')->count());
        $room401 = (int) DB::table('locations')->where('hams_room_number', '401')->value('id');
        $this->assertDatabaseHas('assets', ['asset_tag' => 'HBR-ENG-TV-0003', 'model_id' => $this->television, 'location_id' => $room401,
            'hams_department_id' => $this->department, 'purchase_date' => '2026-03-15', 'company_id' => $this->property]);
        $this->assertSame(1, DB::table('suppliers')->count());
        $this->assertSame(6, DB::table('hams_asset_history')->where('action', 'registered')->count());
        // The Standard room was not part of it.
        $this->assertSame(0, DB::table('assets')->where('location_id', DB::table('locations')->where('hams_room_number', '203')->value('id'))->count());
    }

    public function test_an_unticked_floor_is_left_out_and_a_changed_choice_needs_a_new_preview()
    {
        $executive = $this->roomClass('Executive', [$this->television => 2]);
        $this->room('2', '201', $executive);
        $this->room('4', '401', $executive);
        $other = DB::table('departments')->insertGetId(['name' => 'Housekeeping', 'hams_code' => 'HK', 'company_id' => $this->property, 'created_at' => now()]);

        $token = $this->preview($executive, ['floor_ids' => [$this->floors['2']]]);
        $this->get('/asset-registry/register-by-room-class?class='.$executive)->assertSee('Register 2 assets in 1 room')->assertDontSee('<td>401</td>', false);

        // Anything different from the preview saves nothing and shows a new preview saying so.
        foreach ([['floor_ids' => array_values($this->floors)], ['floor_ids' => [$this->floors['2']], 'department_id' => $other],
            ['floor_ids' => [$this->floors['2']], 'purchase_date' => '2026-03-16'], ['floor_ids' => [$this->floors['2']], 'supplier' => 'Carrier PH'],
            ['floor_ids' => [$this->floors['2']], 'order_number' => 'PO-1']] as $changed) {
            $this->register($executive, ['confirmed' => $token] + $changed)->assertSessionHas('classPreview.changed', true);
        }
        $this->get('/asset-registry/register-by-room-class?class='.$executive)->assertSee('Something changed since the preview');
        DB::table('hams_room_class_items')->where('room_class_id', $executive)->update(['quantity' => 5]);
        $this->register($executive, ['confirmed' => $token, 'floor_ids' => [$this->floors['2']]])->assertSessionHas('classPreview.assets', 5);
        $this->assertSame(0, DB::table('assets')->count());

        // A second press of Register saves nothing more: the tags have moved on.
        $token = $this->preview($executive, ['floor_ids' => [$this->floors['2']]]);
        $this->register($executive, ['confirmed' => $token, 'floor_ids' => [$this->floors['2']]])->assertSessionHas('success');
        $this->register($executive, ['confirmed' => $token, 'floor_ids' => [$this->floors['2']]])->assertSessionHas('classPreview.changed', true);
        $this->assertSame(5, DB::table('assets')->count());
    }

    public function test_registering_by_room_class_is_checked()
    {
        $empty = $this->roomClass('Empty');
        $executive = $this->roomClass('Executive', [$this->aircon => 1]);
        $this->room('2', '201', $executive);
        $this->room('3', '301', $empty);

        $this->register($executive, ['purchase_date' => ''])->assertSessionHasErrors(['purchase_date' => 'Enter the purchase date. It is needed to work out the asset\'s depreciation.']);
        $this->register($executive, ['department_id' => ''])->assertSessionHasErrors('department_id');
        $this->register($executive, ['floor_ids' => [$this->floors['3']]])->assertSessionHasErrors(['floor_ids' => 'Tick at least one floor with rooms of this type.']);
        $this->register($executive, ['floor_ids' => []])->assertSessionHasErrors('floor_ids');
        // Floors unticked before the error stay unticked.
        $this->assertDoesNotMatchRegularExpression('/value="'.$this->floors['2'].'"\s+checked/', $this->get('/asset-registry/register-by-room-class')->getContent());
        $this->register($empty)->assertSessionHasErrors(['room_class_id' => 'This room type holds nothing yet. Add models to it on the Room types page first.']);
        $this->register($this->roomClass('Theirs', [$this->aircon => 1], $this->property('MNL')))->assertSessionHasErrors('room_class_id');

        $heater = AssetModel::factory()->create(['name' => 'Heater', 'fieldset_id' => null,
            'category_id' => Category::factory()->create(['name' => 'Heater', 'category_type' => 'asset'])->id])->id;
        $cold = $this->roomClass('Cold', [$heater => 1]);
        $this->room('4', '401', $cold);
        $this->register($cold)->assertSessionHasErrors('model_id');

        $fieldset = CustomFieldset::factory()->create(['name' => 'Specs']);
        $fieldset->fields()->attach(CustomField::factory()->create(['name' => 'Horsepower'])->id, ['required' => 1, 'order' => 1]);
        DB::table('models')->where('id', $this->aircon)->update(['fieldset_id' => $fieldset->id]);
        $this->register($executive)->assertSessionHasErrors(['room_class_id' => 'Daikin Split has spec fields that must be filled in. Register it on the Register asset page instead.']);
        $this->assertSame(0, DB::table('assets')->count());
    }

    public function test_staff_with_asset_rights_can_register_by_room_class()
    {
        $executive = $this->roomClass('Executive', [$this->aircon => 1]);
        $this->room('2', '201', $executive);

        $this->member('Staff', '{}');
        $this->get('/asset-registry/register-by-room-class')->assertForbidden();
        $this->member('Staff', '{"assets.edit":"1"}');
        $this->get('/asset-registry/register-by-room-class')->assertOk()->assertSee('Executive');
        $this->register($executive, ['confirmed' => $this->preview($executive)])->assertSessionHas('success', '1 asset registered in 1 room.');
    }
}
