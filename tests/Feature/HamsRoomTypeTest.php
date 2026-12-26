<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Database\Seeders\HamsModelSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

/** Kind of space and room type of each room, the usual contents of a room type, and asset areas (TI2-183). */
class HamsRoomTypeTest extends TestCase
{
    private int $property;

    private int $floor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->property = $this->property('HBR');
        $this->floor = $this->floor($this->property, '2');
        $this->member();
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    private function floor(int $property, string $name): int
    {
        return DB::table('locations')->insertGetId(['name' => $name, 'company_id' => $property, 'hams_type' => 'floor', 'hams_sort_order' => (int) $name]);
    }

    private function member(string $role = 'Property Admin', string $permissions = '{}', bool $property = true): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => $permissions]);
        $user->groups()->attach(Group::firstOrCreate(['name' => $role], ['permissions' => '{}']));
        if ($property) {
            $user->companies()->attach($this->property);
        }
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    /** @param  array<int, int>  $holds  model id => quantity */
    private function type(string $name, array $holds = [], ?int $property = null, string $area = 'bedroom'): int
    {
        $id = DB::table('hams_room_classes')->insertGetId(['company_id' => $property ?? $this->property, 'name' => $name]);
        foreach ($holds as $model => $quantity) {
            DB::table('hams_room_class_items')->insert(['room_class_id' => $id, 'model_id' => $model, 'quantity' => $quantity, 'hams_area' => $area]);
        }

        return $id;
    }

    private function room(string $number, ?int $type = null, string $kind = 'guest_room', ?int $floor = null, ?int $property = null): int
    {
        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $property ?? $this->property, 'parent_id' => $floor ?? $this->floor,
            'hams_type' => 'room', 'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => $kind, 'hams_room_class_id' => $type]);
    }

    private function model(string $type, string $name, ?string $code = null, ?string $area = null): int
    {
        $category = DB::table('categories')->where('name', $type)->value('id')
            ?? Category::factory()->create(['name' => $type, 'category_type' => 'asset', 'hams_code' => $code, 'hams_area' => $area])->id;

        return AssetModel::factory()->create(['name' => $name, 'fieldset_id' => null, 'category_id' => $category])->id;
    }

    private function addRoom(array $fields)
    {
        return $this->from('/floors-and-rooms/rooms/create')->post('/floors-and-rooms/rooms', $fields + ['floor_id' => $this->floor, 'number' => '201', 'type' => 'guest_room']);
    }

    /** @return array<string, int> asset type => quantity in the room type, over every area */
    private function holds(string $name): array
    {
        return DB::table('hams_room_class_items as item')->join('hams_room_classes as class', 'class.id', '=', 'item.room_class_id')
            ->join('models', 'models.id', '=', 'item.model_id')->join('categories', 'categories.id', '=', 'models.category_id')
            ->where('class.company_id', $this->property)->where('class.name', $name)->groupBy('categories.name')
            ->selectRaw('categories.name as type, sum(item.quantity) as total')->pluck('total', 'type')->map(fn ($quantity) => (int) $quantity)->all();
    }

    public function test_the_add_room_form_asks_for_the_kind_of_space_and_then_the_room_type()
    {
        $this->type('Standard', [$this->model('Television', 'Hotel TV') => 2]);
        $suite = $this->type('Suite', [$this->model('Television', 'Hotel TV 2') => 1]);
        DB::table('hams_room_class_items')->insert(['room_class_id' => $suite, 'model_id' => $this->model('Stove', 'Cooker'), 'quantity' => 1, 'hams_area' => 'kitchen']);
        $this->type('Empty');

        $page = $this->addPage();
        $this->assertSame(1, preg_match('/Floor.*Kind of space.*Guest room.*Public area.*Back of house.*Room number.*Room name.*Room type/s', $page));
        foreach (['Standard, 2 assets, no kitchen', 'Suite, 2 assets, with kitchen', 'Empty, nothing listed yet', 'New room type'] as $choice) {
            $this->assertStringContainsString($choice, $page);
        }
        $this->assertStringNotContainsString('Room class', $this->get('/floors-and-rooms')->getContent());
    }

    /** The Add room page, as it opens or as it comes back with an error. */
    private function addPage(): string
    {
        return $this->get('/floors-and-rooms/rooms/create')->assertOk()->getContent();
    }

    public function test_the_add_pages_show_what_each_room_type_holds_and_need_the_right()
    {
        $standard = $this->type('Standard', [$this->model('Bed', 'King bed', 'BED', 'bedroom') => 2, $this->model('Toilet', 'Toilet', 'TOI', 'bathroom') => 1]);
        $theirFloor = DB::table('locations')->insertGetId(['name' => 'Their floor', 'company_id' => $this->property('MNL'), 'hams_type' => 'floor']);
        foreach (['create' => 'Add room', 'range' => 'Add several rooms'] as $page => $title) {
            $this->get("/floors-and-rooms/rooms/$page?floor=$theirFloor")->assertOk()->assertSee("<h1>$title</h1>", false)
                ->assertSee('data-holds="'.$standard.'"', false)->assertSeeInOrder(['What this room holds', 'Standard, 3 assets, no kitchen', 'Bedroom and living', 'Bed', '× 2', 'Bathroom', 'Toilet'])
                ->assertDontSee('Their floor');
        }
        $this->member('Staff');
        $this->get('/floors-and-rooms/rooms/create')->assertForbidden();
        $this->get('/floors-and-rooms/rooms/range')->assertForbidden();
    }

    public function test_a_guest_room_needs_a_room_type_and_other_spaces_never_get_one()
    {
        $standard = $this->type('Standard');
        $this->addRoom([])->assertSessionHasErrors(['room_class_id' => 'Choose a room type.']);
        $this->assertStringContainsString('Choose a room type.', $this->addPage());
        $this->addRoom(['room_class_id' => 'abc'])->assertSessionHasErrors(['room_class_id' => 'Choose a room type from the list.']);
        $this->addRoom(['room_class_id' => [$standard]])->assertSessionHasErrors('room_class_id');
        $this->post('/floors-and-rooms/rooms/range', ['floor_id' => $this->floor, 'from' => 1, 'to' => 3, 'type' => 'guest_room', 'confirm' => 1])->assertSessionHasErrors('room_class_id');
        $this->assertDatabaseMissing('locations', ['hams_type' => 'room']);

        $this->addRoom(['room_class_id' => $standard])->assertSessionHasNoErrors();
        $this->addRoom(['number' => 'L1', 'type' => 'public_area', 'room_class_id' => $standard])->assertSessionHasNoErrors();
        $this->addRoom(['number' => 'L2', 'type' => 'back_of_house'])->assertSessionHasNoErrors();
        $this->post('/floors-and-rooms/rooms/range', ['floor_id' => $this->floor, 'from' => 1, 'to' => 2, 'type' => 'public_area', 'room_class_id' => 'new',
            'new_type_name' => 'Lounge', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['201' => $standard, '1' => null, '2' => null, 'L1' => null, 'L2' => null],
            DB::table('locations')->where('hams_type', 'room')->orderByRaw('hams_room_class_id IS NULL')->orderBy('hams_room_number')->pluck('hams_room_class_id', 'hams_room_number')->all());
        $this->assertDatabaseMissing('hams_room_classes', ['name' => 'Lounge']);
    }

    public function test_a_new_room_type_can_be_made_while_adding_a_room()
    {
        $television = $this->model('Television', 'Hotel TV');
        $stove = $this->model('Stove', 'Cooker');
        $suite = $this->type('Suite', [$television => 2]);
        DB::table('hams_room_class_items')->insert(['room_class_id' => $suite, 'model_id' => $stove, 'quantity' => 1, 'hams_area' => 'kitchen']);
        $theirs = $this->type('Theirs', [$television => 5], $this->property('MNL'));

        $this->addRoom(['room_class_id' => 'new'])->assertSessionHasErrors(['new_type_name' => 'Name the new room type.']);
        $this->addRoom(['room_class_id' => 'new', 'new_type_name' => ' suite '])->assertSessionHasErrors(['new_type_name' => 'This property already has a room type with this name.']);
        $this->addRoom(['room_class_id' => 'new', 'new_type_name' => 'Deluxe', 'new_type_copy' => $theirs])->assertSessionHasErrors('new_type_copy');
        $this->assertDatabaseMissing('hams_room_classes', ['name' => 'Deluxe']);

        $this->addRoom(['room_class_id' => 'new', 'new_type_name' => ' Deluxe  king ', 'new_type_copy' => $suite])->assertSessionHasNoErrors();
        $this->assertSame(['Television' => 2], $this->holds('Deluxe king'));
        $this->assertDatabaseHas('locations', ['hams_room_number' => '201', 'hams_room_class_id' => DB::table('hams_room_classes')->where('name', 'Deluxe king')->value('id')]);
        $this->addRoom(['number' => '202', 'room_class_id' => 'new', 'new_type_name' => 'Family', 'new_type_copy' => $suite, 'new_type_kitchen' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Stove' => 1, 'Television' => 2], $this->holds('Family'));
        // A number that is taken saves neither the room nor its new type.
        $this->addRoom(['number' => '202', 'room_class_id' => 'new', 'new_type_name' => 'Penthouse'])->assertSessionHasErrors('number');
        $this->assertDatabaseMissing('hams_room_classes', ['name' => 'Penthouse']);
        $this->assertStringContainsString('value="Penthouse"', $this->addPage());

        // Several rooms: the preview saves nothing and carries the new type to its confirmation.
        $range = ['floor_id' => $this->floor, 'from' => 301, 'to' => 303, 'type' => 'guest_room', 'room_class_id' => 'new', 'new_type_name' => 'Junior', 'new_type_copy' => $suite];
        $this->post('/floors-and-rooms/rooms/range', $range)->assertOk()->assertSee('Guest room &middot; Junior', false)
            ->assertSee('name="new_type_name" value="Junior"', false)->assertSee('name="new_type_copy" value="'.$suite.'"', false);
        $this->assertDatabaseMissing('hams_room_classes', ['name' => 'Junior']);
        $this->post('/floors-and-rooms/rooms/range', $range + ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('locations')->where('hams_room_class_id', DB::table('hams_room_classes')->where('name', 'Junior')->value('id'))->count());
    }

    public function test_a_hotel_without_room_types_is_offered_the_usual_ones_in_the_same_form()
    {
        $this->seed(HamsModelSeeder::class);
        foreach (['value="usual:Standard"', 'value="usual:2-bedroom"', 'Standard, 30 assets, no kitchen', '1-bedroom, 44 assets, with kitchen'] as $choice) {
            $this->assertStringContainsString($choice, $this->addPage());
        }
        $this->addRoom(['room_class_id' => 'usual:Penthouse'])->assertSessionHasErrors('room_class_id');
        $this->addRoom(['room_class_id' => 'usual:Executive'])->assertSessionHasNoErrors();
        $this->assertSame(['1-bedroom', '2-bedroom', 'Executive', 'Standard'], DB::table('hams_room_classes')->where('company_id', $this->property)->orderBy('name')->pluck('name')->all());
        $this->assertDatabaseHas('locations', ['hams_room_number' => '201', 'hams_room_class_id' => DB::table('hams_room_classes')->where('name', 'Executive')->value('id')]);
        $this->assertStringNotContainsString('This property has no room types yet', $this->addPage());
        // Sent a second time (an old page), it uses the types that are there.
        $this->addRoom(['number' => '202', 'room_class_id' => 'usual:Executive'])->assertSessionHasNoErrors();
        $this->assertSame(4, DB::table('hams_room_classes')->count());
    }

    public function test_the_usual_room_types_come_with_their_usual_contents()
    {
        $this->seed(HamsModelSeeder::class);
        $this->post('/floors-and-rooms/room-classes/starter')->assertSessionHas('success', '4 room types added.');

        $standard = $this->holds('Standard');
        $this->assertSame([30, 2, 2, 1], [array_sum($standard), $standard['Bedside lamp'], $standard['Bedside table'], $standard['Bidet']]);
        $this->assertArrayNotHasKey('Refrigerator', $standard);
        $executive = $this->holds('Executive');
        $this->assertEqualsCanonicalizing(['Coffee machine', 'Sofa', 'Coffee table', 'Floor lamp', 'Bathtub'], array_keys(array_diff_key($executive, $standard)));
        $one = $this->holds('1-bedroom');
        $this->assertEqualsCanonicalizing(['Refrigerator', 'Microwave', 'Stove', 'Range hood', 'Kitchen sink', 'Kitchen cabinet', 'Dining table'], array_keys(array_diff_key($one, $executive)));
        $this->assertSame([2, 2], [$one['Television'], $one['Air conditioner']]);
        $two = $this->holds('2-bedroom');
        $this->assertSame([2, 2, 4, 3, 1], [$two['Bed'], $two['Toilet'], $two['Bedside lamp'], $two['Television'], $two['Stove']]);
        // The kitchen gets the room-size refrigerator, not the commercial one.
        $this->assertSame(['Generic Room Refrigerator'], DB::table('hams_room_class_items')->join('models', 'models.id', '=', 'model_id')->where('models.name', 'like', '%Refrigerator%')->distinct()->pluck('models.name')->all());
        $this->get('/floors-and-rooms/room-classes/'.DB::table('hams_room_classes')->where('name', '1-bedroom')->value('id').'/edit')->assertSeeInOrder(['Entrance and safety', 'Bedroom and living', 'Bathroom', 'Kitchen']);
    }

    public function test_types_missing_from_the_shared_list_are_named_and_an_empty_room_type_can_be_filled()
    {
        $this->model('Television', 'Hotel TV', 'TV', 'bedroom');
        $empty = $this->type('Standard');
        $full = $this->type('Suite', [$this->model('Bed', 'King bed', 'BED', 'bedroom') => 1]);

        $this->post("/floors-and-rooms/room-classes/$empty/fill", ['new_type_copy' => 'usual:Standard'])
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'Standard now holds 2 assets.') && str_contains($message, 'Not in the shared asset list yet, so left out: ') && str_contains($message, 'Toilet'));
        $this->assertSame(['Bed' => 1, 'Television' => 1], $this->holds('Standard'));
        // What a hotel set itself is never replaced.
        $this->post("/floors-and-rooms/room-classes/$full/fill", ['new_type_copy' => 'usual:Standard'])->assertSessionHasErrors('class');
        $this->assertSame(['Bed' => 1], $this->holds('Suite'));
        $this->post('/floors-and-rooms/room-classes', ['name' => 'Deluxe', 'new_type_copy' => $full])->assertSessionHasNoErrors();
        $this->assertSame(['Bed' => 1], $this->holds('Deluxe'));

        $theirs = $this->type('Theirs', [], $this->property('MNL'));
        $this->post("/floors-and-rooms/room-classes/$theirs/fill", ['new_type_copy' => 'usual:Standard'])->assertNotFound();
        $this->member('Staff');
        $this->post("/floors-and-rooms/room-classes/$empty/fill", ['new_type_copy' => 'usual:Standard'])->assertForbidden();
    }

    public function test_a_room_can_change_its_kind_of_space_and_type_and_keeps_its_assets()
    {
        $television = $this->model('Television', 'Hotel TV');
        $bed = $this->model('Bed', 'King bed');
        $sofa = $this->model('Sofa', 'Two-seat sofa');
        $standard = $this->type('Standard', [$sofa => 1]);
        $suite = $this->type('Suite', [$television => 2, $bed => 1]);
        $room = $this->room('201', $standard);
        $status = Statuslabel::factory()->readyToDeploy()->create();
        $retired = Statuslabel::factory()->create(['archived' => 1]);
        foreach ([[$television, $status->id], [$sofa, $status->id], [$bed, $retired->id]] as $i => [$model, $state]) {
            DB::table('assets')->insert(['asset_tag' => 'HBR-'.$i, 'model_id' => $model, 'status_id' => $state, 'company_id' => $this->property, 'location_id' => $room]);
        }
        $save = fn (int $room, array $fields) => $this->patch("/floors-and-rooms/rooms/$room", $fields + ['name' => '', 'status' => 'in_service']);

        $save($room, ['type' => 'guest_room', 'room_class_id' => $suite])->assertRedirect("/floors-and-rooms/rooms/change-type?rooms%5B0%5D=$room&type=$suite");
        $this->post('/floors-and-rooms/rooms/type', ['confirmed' => 1, 'rooms' => [$room], 'bulk_type' => $suite])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('assets')->where('location_id', $room)->whereNull('deleted_at')->count());
        // The retired bed does not count, so a bed can be added.
        $this->get('/floors-and-rooms')->assertSee('2 to add, 1 extra');

        $save($room, ['type' => 'guest_room', 'room_class_id' => ''])->assertSessionHasErrors(['room_class_id' => 'Choose a room type.']);
        $save($room, ['type' => 'public_area', 'room_class_id' => $suite])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $room, 'hams_room_type' => 'public_area', 'hams_room_class_id' => null]);
        $save($room, ['type' => 'guest_room'])->assertSessionHasErrors('room_class_id');
        $save($room, ['type' => 'suite', 'room_class_id' => $suite])->assertSessionHasErrors('type');
        $this->assertSame(['Room class changed', 'Kind of space changed'], DB::table('hams_location_history')->where('location_id', $room)->orderBy('id')->pluck('action')->all());
        $this->get('/workspace/history')->assertSee(['Kind of space changed', 'Room type changed', 'Guest room', 'Public area', 'Suite'])->assertDontSeeText('Room class');

        // A room from before room types stays valid and can still be renamed without one.
        $old = $this->room('202');
        $save($old, ['name' => 'Corner', 'type' => 'guest_room', 'room_class_id' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $old, 'name' => 'Corner', 'hams_room_class_id' => null]);
        $theirs = $this->type('Theirs', [], $this->property('MNL'));
        $save($old, ['type' => 'guest_room', 'room_class_id' => $theirs])->assertSessionHasErrors('room_class_id');
    }

    public function test_rooms_are_filtered_by_type_and_many_get_one_at_once()
    {
        $standard = $this->type('Standard');
        $suite = $this->type('Suite');
        [$first, $second, $typed, $lobby] = [$this->room('201'), $this->room('202'), $this->room('203', $suite), $this->room('L1', null, 'public_area')];
        $rows = fn (string $type) => array_values(array_filter([$first, $second, $typed, $lobby],
            fn ($id) => str_contains($this->get("/floors-and-rooms?floor={$this->floor}&type=$type")->assertOk()->getContent(), 'id="room-'.$id.'"')));

        $this->assertSame([$first, $second], $rows('none'));
        $this->assertSame([$typed], $rows((string) $suite));
        $this->assertSame([$first, $second, $typed, $lobby], $rows('nonsense'));
        $this->get('/floors-and-rooms?type='.$standard)->assertSee('No rooms on this floor match.')->assertDontSee('id="remove-floor"', false);
        // Only guest rooms can be ticked.
        $page = $this->get('/floors-and-rooms')->getContent();
        $this->assertSame(3, substr_count($page, 'name="rooms[]"'));

        $set = fn (array $rooms, mixed $type) => $this->from('/floors-and-rooms?type=none')->post('/floors-and-rooms/rooms/type', ['rooms' => $rooms, 'bulk_type' => $type]);
        $set([], $standard)->assertSessionHasErrors(['rooms' => 'Tick at least one room.']);
        $set([$first], '')->assertSessionHasErrors('bulk_type');
        $set([$first, $lobby], $standard)->assertSessionHasErrors(['rooms' => 'Only guest rooms have a room type.']);
        $this->assertDatabaseHas('locations', ['id' => $first, 'hams_room_class_id' => null]);
        $set([$first, $second, $typed], $suite)->assertSessionHasNoErrors()->assertRedirect('/floors-and-rooms?type=none')->assertSessionHas('success', '2 rooms are now Suite.');
        $this->assertSame(3, DB::table('locations')->where('hams_room_class_id', $suite)->count());
        // The room that already was a Suite has nothing to record.
        $this->assertSame([$first, $second], DB::table('hams_location_history')->where('action', 'Room class changed')->orderBy('location_id')->pluck('location_id')->all());
    }

    public function test_many_rooms_cannot_be_changed_across_properties_or_without_the_right()
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $standard = $this->type('Standard');
        $mine = $this->room('201');
        $other = $this->property('MNL');
        $theirType = $this->type('Theirs', [], $other);
        $theirFloor = $this->floor($other, '1');
        $theirs = $this->room('101', null, 'guest_room', $theirFloor, $other);

        $this->post('/floors-and-rooms/rooms/type', ['rooms' => [$mine, $theirs], 'bulk_type' => $standard])->assertNotFound();
        $this->assertCount(1, $securityLog->getRecords());
        $this->post('/floors-and-rooms/rooms/type', ['rooms' => [$mine], 'bulk_type' => $theirType])->assertSessionHasErrors('bulk_type');
        $this->addRoom(['floor_id' => $theirFloor, 'room_class_id' => 'new', 'new_type_name' => 'Sneaky'])->assertNotFound();
        $this->assertDatabaseMissing('hams_room_classes', ['name' => 'Sneaky']);
        $this->member('Staff', '{"assets.edit":"1"}');
        $this->post('/floors-and-rooms/rooms/type', ['rooms' => [$mine], 'bulk_type' => $standard])->assertForbidden();
        $this->assertSame(0, DB::table('locations')->whereNotNull('hams_room_class_id')->count());
        $this->get('/floors-and-rooms')->assertOk()->assertSee('No type yet')->assertDontSee('name="rooms[]"', false);
    }

    public function test_the_same_model_can_be_in_two_areas_of_a_room_type_and_registers_there()
    {
        $television = $this->model('Television', 'Hotel TV', 'TV', 'bedroom');
        $suite = $this->type('Suite');
        $room = $this->room('201', $suite);
        $item = fn (array $fields) => $this->post("/floors-and-rooms/room-classes/$suite/items", $fields + ['model_id' => $television]);
        $item(['quantity' => 1])->assertSessionHasNoErrors();
        $item(['quantity' => 2, 'area' => 'kitchen'])->assertSessionHasNoErrors();
        $item(['quantity' => 1, 'area' => 'garage'])->assertSessionHasErrors('area');
        $this->assertSame(['bedroom' => 1, 'kitchen' => 2], DB::table('hams_room_class_items')->orderBy('hams_area')->pluck('quantity', 'hams_area')->map(fn ($count) => (int) $count)->all());

        Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use']);
        $department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        $form = ['room_class_id' => $suite, 'floor_ids' => [$this->floor], 'department_id' => $department, 'purchase_date' => '2026-03-15'];
        $this->post('/asset-registry/register-by-room-class', $form)->assertSessionHas('classPreview');
        $this->post('/asset-registry/register-by-room-class', $form + ['confirmed' => session('classPreview.token')])->assertSessionHas('success', '3 assets registered in 1 room.');
        $this->assertSame(['bedroom', 'kitchen', 'kitchen'], DB::table('assets')->where('location_id', $room)->orderBy('hams_area')->pluck('hams_area')->all());

        $item(['quantity' => 0, 'area' => 'kitchen'])->assertSessionHasNoErrors();
        $this->assertSame(['bedroom'], DB::table('hams_room_class_items')->pluck('hams_area')->all());
    }

    public function test_an_asset_shows_the_usual_area_of_its_type_until_it_gets_its_own()
    {
        $television = $this->model('Television', 'Hotel TV', 'TV', 'bedroom');
        $status = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use']);
        $asset = DB::table('assets')->insertGetId(['asset_tag' => 'HBR-1', 'model_id' => $television, 'status_id' => $status->id, 'company_id' => $this->property,
            'location_id' => $this->room('201'), 'created_at' => now(), 'updated_at' => now()]);
        $area = fn () => preg_match('/<dt>Area in the room<\/dt><dd>([^<]*)</', $this->get("/asset-registry/$asset")->assertOk()->getContent(), $match) ? $match[1] : null;
        $save = function (array $fields) use ($asset, $television, $status) {
            preg_match('/name="version" value="([^"]+)"/', $this->get("/asset-registry/$asset/edit")->assertOk()->getContent(), $version);

            return $this->patch("/asset-registry/$asset", $fields + ['category_id' => DB::table('models')->where('id', $television)->value('category_id'),
                'model_id' => $television, 'status_id' => $status->id, 'version' => html_entity_decode($version[1])]);
        };

        $this->assertSame('Bedroom and living', $area());
        $save(['area' => 'garage'])->assertSessionHasErrors('area');
        $save(['area' => 'kitchen'])->assertSessionHasNoErrors();
        $this->assertSame('Kitchen', $area());
        // A form without the field keeps the asset's area.
        $save(['name' => 'Second TV'])->assertSessionHasNoErrors();
        $this->assertSame('Kitchen', $area());
        $this->get("/asset-registry/$asset/history")->assertSee(['Area', 'Kitchen']);

        $department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        $this->get('/asset-registry/register')->assertSee('Usual area of this type');
        $this->post('/asset-registry', ['category_id' => DB::table('models')->where('id', $television)->value('category_id'), 'model_id' => $television, 'area' => 'bathroom',
            'department_id' => $department, 'purchase_date' => '2026-03-15', 'room_ids' => [DB::table('locations')->where('hams_room_number', '201')->value('id')]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['asset_tag' => 'HBR-ENG-TV-0001', 'hams_area' => 'bathroom']);
    }

    public function test_the_seeder_adds_the_catalogue_and_keeps_what_the_super_admin_changed()
    {
        $this->seed(HamsModelSeeder::class);
        $this->assertSame(54, DB::table('categories')->whereIn('name', array_keys(HamsModelSeeder::CODES))->whereNotNull('hams_code')->count());
        $this->assertSame(['bathroom', 'kitchen', null], array_map(fn ($name) => DB::table('categories')->where('name', $name)->value('hams_area'), ['Toilet', 'Microwave', 'Pool pump']));
        $this->assertDatabaseHas('models', ['name' => 'Generic Bed', 'manufacturer_id' => DB::table('manufacturers')->where('name', 'Generic')->value('id')]);
        foreach (HamsModelSeeder::CODES as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2,4}$/', $code);
        }

        DB::table('categories')->where('name', 'Desk')->update(['hams_area' => 'entrance', 'hams_code' => 'WORK']);
        $counts = fn () => [DB::table('categories')->count(), DB::table('models')->count(), DB::table('manufacturers')->count()];
        $before = $counts();
        $this->seed(HamsModelSeeder::class);
        $this->assertSame($before, $counts());
        $this->assertDatabaseHas('categories', ['name' => 'Desk', 'hams_area' => 'entrance', 'hams_code' => 'WORK']);
    }

    public function test_the_super_admin_sets_the_usual_area_of_an_asset_type()
    {
        $this->model('Aquarium', 'Fish tank', 'AQ');
        $type = DB::table('categories')->where('name', 'Aquarium')->value('id');
        $this->patch('/asset-types', ['areas' => [$type => 'bedroom']])->assertForbidden();

        $this->member('Super Admin', '{}', false);
        $this->get('/asset-types')->assertOk()->assertSee(['Usual area', 'No usual area']);
        $this->patch('/asset-types', ['areas' => [$type => 'garage']])->assertSessionHasErrors('areas.'.$type);
        $this->patch('/asset-types', ['areas' => [$type => 'bedroom']])->assertSessionHas('success', 'Asset types saved.');
        $this->assertDatabaseHas('categories', ['id' => $type, 'hams_area' => 'bedroom', 'hams_code' => 'AQ']);
        $this->patch('/asset-types', ['areas' => [$type => '']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('categories', ['id' => $type, 'hams_area' => null]);
        $this->patch('/asset-types', ['areas' => [99999999 => 'bedroom']])->assertNotFound();
    }
}
