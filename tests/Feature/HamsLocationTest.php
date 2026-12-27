<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

class HamsLocationTest extends TestCase
{
    private function property(string $code): int
    {
        $this->flushSession();
        $superAdmin = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $superAdmin->groups()->attach(Group::firstOrCreate(['name' => 'Super Admin'], ['permissions' => '{}']));
        $this->actingAs($superAdmin);
        $this->post('/properties', ['name' => 'Hotel '.$code, 'code' => $code])->assertRedirect();

        return DB::table('companies')->where('property_code', $code)->value('id');
    }

    private function member(int $property, string $role = 'Property Admin'): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function floor(string $name, int $order = 0): int
    {
        $this->post('/floors-and-rooms/floors', ['name' => $name, 'sort_order' => $order])->assertSessionHasNoErrors();

        return DB::table('locations')->where('hams_type', 'floor')->where('name', $name)->latest('id')->value('id');
    }

    private function room(int $floor, string $number, string $type = 'guest_room'): int
    {
        $this->post('/floors-and-rooms/rooms', ['floor_id' => $floor, 'number' => $number, 'type' => $type, 'room_class_id' => 'usual:Standard'])
            ->assertSessionHasNoErrors();

        return DB::table('locations')->where('parent_id', $floor)->where('hams_room_number', $number)->value('id');
    }

    public function test_page_renders()
    {
        $property = $this->property('MNL-01');
        $this->member($property);
        $this->floor('Ground');
        $this->get('/floors-and-rooms')->assertOk()->assertSee('Floors and rooms')->assertSee('Hotel MNL-01')->assertSee('Add floor');
        $this->member($property, 'Staff');
        $this->get('/floors-and-rooms')->assertOk()->assertSee('Ground')->assertDontSee('Add floor');
    }

    public function test_requires_permission()
    {
        $property = $this->property('MNL-01');
        $this->get('/floors-and-rooms')->assertForbidden();
        $this->member($property);
        $floor = $this->floor('Ground');
        foreach (['Staff', 'Maintenance Personnel'] as $role) {
            $this->member($property, $role);
            $this->post('/floors-and-rooms/floors', ['name' => 'Roof', 'sort_order' => 9])->assertForbidden();
            $this->post('/floors-and-rooms/rooms', ['floor_id' => $floor, 'number' => '101', 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])->assertForbidden();
            $this->patch('/floors-and-rooms/floors/'.$floor, ['name' => 'Lobby', 'sort_order' => 0])->assertForbidden();
            $this->delete('/floors-and-rooms/floors/'.$floor)->assertForbidden();
        }
        $this->member($property, 'Unrelated group');
        $this->get('/floors-and-rooms')->assertForbidden();
        $this->assertDatabaseCount('hams_location_history', 1);
    }

    public function test_floors_and_rooms_are_ordered_and_room_numbers_unique_per_property()
    {
        $first = $this->property('MNL-01');
        $second = $this->property('CEB-01');
        $this->member($first);
        $upper = $this->floor('2', 2);
        $ground = $this->floor('Ground', 0);
        $this->room($upper, '1001');
        $this->room($upper, '201');
        $this->room($ground, 'PH 1', 'public_area');
        $this->get('/floors-and-rooms')->assertSeeInOrder(['Ground', 'PH 1'])->assertDontSee('1001');
        $this->get("/floors-and-rooms?floor=$upper")->assertSeeInOrder(['<strong>201<', '<strong>1001<'], false);

        $this->post('/floors-and-rooms/rooms', ['floor_id' => $ground, 'number' => ' 2 01 ', 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])
            ->assertSessionHasErrors(['number' => 'Room 2 01 already exists in this property.']);
        $this->post('/floors-and-rooms/rooms', ['floor_id' => $ground, 'number' => 'ph1', 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])
            ->assertSessionHasErrors('number');
        foreach (['', 'A/1', 'bad type'] as $number) {
            $this->post('/floors-and-rooms/rooms', ['floor_id' => $ground, 'number' => $number, 'type' => 'suite'])
                ->assertSessionHasErrors();
        }

        $this->member($second);
        $this->room($this->floor('1'), '201');
        $this->assertSame(2, DB::table('locations')->where('hams_room_key', '201')->count());
    }

    public function test_floor_names_are_unique_per_property_and_room_zero_is_refused()
    {
        $first = $this->property('MNL-01');
        $second = $this->property('CEB-01');
        $this->member($first);
        $ground = $this->floor('Ground');
        $upper = $this->floor('2');

        $this->post('/floors-and-rooms/floors', ['name' => ' ground ', 'sort_order' => 5])
            ->assertSessionHasErrors(['name' => 'There is already a floor called ground. Give this one a different name.']);
        $this->patch("/floors-and-rooms/floors/$upper", ['name' => 'Ground', 'sort_order' => 2])->assertSessionHasErrors('name');
        $this->patch("/floors-and-rooms/floors/$ground", ['name' => 'Ground', 'sort_order' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('locations')->where('hams_type', 'floor')->where('name', 'Ground')->count());

        // The message sits beside the field of the form that was sent, once, so it's seen on a phone too.
        $page = $this->from('/floors-and-rooms')->followingRedirects()->post('/floors-and-rooms/floors', ['_form' => 'add-floor', 'name' => 'Ground', 'sort_order' => 5])->getContent();
        $this->assertSame(1, substr_count($page, 'already a floor called Ground'));
        $this->assertMatchesRegularExpression('/name="_form" value="add-floor".*already a floor called Ground/s', $page);
        // A refused rename stays in its own row, which opens; the Add floor form stays empty.
        $page = $this->from('/floors-and-rooms')->followingRedirects()->patch("/floors-and-rooms/floors/$upper", ['_form' => "floor-$upper", 'name' => 'Ground', 'sort_order' => 2])->getContent();
        $this->assertSame(1, substr_count($page, 'already a floor called Ground'));
        $this->assertMatchesRegularExpression('/<dialog id="edit-floor"[^>]* data-open.*value="floor-'.$upper.'".*value="Ground".*already a floor called Ground/s', $page);
        $this->assertMatchesRegularExpression('/value="add-floor">\s*<label>[^<]*<input name="name" required maxlength="50" value=""/', $page);

        foreach (['0', '00', '0-0'] as $number) {
            $this->post('/floors-and-rooms/rooms', ['floor_id' => $ground, 'number' => $number, 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])
                ->assertSessionHasErrors(['number' => 'Room numbers start at 1, so 0 can\'t be used.']);
        }
        $this->post('/floors-and-rooms/rooms/range', ['floor_id' => $ground, 'from' => 0, 'to' => 5, 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])
            ->assertSessionHasErrors(['from' => 'Room numbers start at 1, so 0 can\'t be used.']);
        $page = $this->get('/floors-and-rooms/rooms/range')->getContent();
        $this->assertSame(1, substr_count($page, 'Room numbers start at 1'));
        $this->assertMatchesRegularExpression('/name="from".*Room numbers start at 1/s', $page);
        $page = $this->from('/floors-and-rooms/rooms/create')->followingRedirects()->post('/floors-and-rooms/rooms', ['floor_id' => $ground, 'number' => '0', 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])->getContent();
        $this->assertSame(1, substr_count($page, 'Room numbers start at 1'));
        $this->room($ground, '10');
        $this->assertSame(0, DB::table('locations')->where('hams_room_key', '0')->count());

        // Another property may use the same floor name.
        $this->member($second);
        $this->floor('Ground');
    }

    public function test_range_is_previewed_and_skips_existing_numbers()
    {
        $this->member($this->property('MNL-01'));
        $floor = $this->floor('1');
        $this->room($floor, '105');
        $range = ['floor_id' => $floor, 'from' => 101, 'to' => 110, 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'];

        $this->post('/floors-and-rooms/rooms/range', $range)->assertOk()
            ->assertSee('9 rooms will be created')->assertSee('Already used, will be skipped');
        $this->assertSame(1, DB::table('locations')->where('hams_type', 'room')->count());

        $this->post('/floors-and-rooms/rooms/range', $range + ['confirm' => 1])
            ->assertSessionHas('success', '9 rooms added. Skipped: 105.');
        $this->assertSame(10, DB::table('locations')->where('hams_type', 'room')->whereNull('deleted_at')->count());
        $this->post('/floors-and-rooms/rooms/range', ['to' => 400] + $range)->assertSessionHasErrors('to');
        $this->post('/floors-and-rooms/rooms/range', ['from' => 111, 'to' => 111, 'confirm' => 1] + $range)
            ->assertSessionHas('success', '1 room added. Skipped: none.');
    }

    public function test_assets_only_in_rooms_and_used_locations_are_kept()
    {
        $property = $this->property('MNL-01');
        $this->member($property);
        $floor = $this->floor('1');
        $used = $this->room($floor, '101');
        $empty = $this->room($floor, '102');
        Asset::factory()->create(['company_id' => $property, 'location_id' => $used, 'rtd_location_id' => $used]);

        $this->delete('/floors-and-rooms/rooms/'.$used)->assertSessionHasErrors('room');
        $this->delete('/floors-and-rooms/floors/'.$floor)->assertSessionHasErrors('floor');
        $this->patch('/floors-and-rooms/rooms/'.$used, ['name' => 'Lobby', 'status' => 'out_of_service'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('locations', ['id' => $used, 'name' => 'Lobby', 'hams_out_of_service' => 1, 'deleted_at' => null]);

        $this->delete('/floors-and-rooms/rooms/'.$empty)->assertSessionHasNoErrors();
        $this->room($floor, '102');
        $emptyFloor = $this->floor('Rooftop', 9);
        $this->delete('/floors-and-rooms/floors/'.$emptyFloor)->assertSessionHasNoErrors();
        $this->assertSoftDeleted('locations', ['id' => $emptyFloor]);
        $this->assertDatabaseHas('hams_location_history', ['location_id' => $used, 'action' => 'Room set out of service']);
    }

    public function test_an_inspected_room_is_kept_after_its_assets_moved_out()
    {
        $property = $this->property('MNL-01');
        $this->member($property);
        $room = $this->room($this->floor('1'), '101');
        DB::table('hams_inspections')->insert(['company_id' => $property, 'room_id' => $room, 'checklist_id' => 1,
            'inspector_id' => 1, 'inspector_name' => 'Ana', 'inspector_role' => 'staff', 'submitted_at' => now()]);

        $this->delete('/floors-and-rooms/rooms/'.$room)->assertSessionHasErrors('room');
        $this->assertDatabaseHas('locations', ['id' => $room, 'deleted_at' => null]);
    }

    public function test_other_properties_are_refused_and_logged()
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $this->member($this->property('MNL-01'));
        $floor = $this->floor('1');
        $room = $this->room($floor, '101');
        $intruder = $this->member($this->property('CEB-01'));
        $this->get('/floors-and-rooms')->assertOk()->assertDontSee('101');
        $this->patch('/floors-and-rooms/floors/999999', ['name' => 'Missing', 'sort_order' => 0])->assertNotFound();
        $this->assertCount(0, $securityLog->getRecords());

        $this->post('/floors-and-rooms/rooms', ['floor_id' => $floor, 'number' => '9', 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])->assertNotFound();
        $this->patch('/floors-and-rooms/floors/'.$floor, ['name' => 'Taken', 'sort_order' => 0])->assertNotFound();
        $this->patch('/floors-and-rooms/rooms/'.$room, ['name' => 'Taken', 'status' => 'in_service'])->assertNotFound();
        $this->delete('/floors-and-rooms/floors/'.$floor)->assertNotFound();

        $this->assertCount(4, $securityLog->getRecords());
        $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Blocked cross-property request'
            && $record->context['user_id'] === $intruder->id && $record->context['method'] === 'PATCH'
            && $record->context['url'] === url('/floors-and-rooms/floors/'.$floor)
            && $record->context['model'] === Location::class && $record->context['ids'] === [$floor]));
    }

    /**
     * Writes that bypass the HAMS screens are stopped by MySQL triggers, which other drivers do not have.
     */
    public function test_database_enforces_rooms_only_two_levels_and_append_only_history()
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Enforced by MySQL triggers.');
        }
        $property = $this->property('MNL-01');
        $this->member($property);
        $floor = $this->floor('1');
        $room = $this->room($floor, '101');

        try {
            Asset::factory()->create(['company_id' => $property, 'location_id' => $floor]);
            $this->fail('An asset was placed directly on a floor.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('only be placed in a room', $exception->getMessage());
        }
        foreach ([['hams_type' => 'room', 'parent_id' => null], ['hams_type' => null, 'parent_id' => $room]] as $row) {
            try {
                DB::table('locations')->insert($row + ['name' => 'Nested', 'company_id' => null]);
                $this->fail('An invalid floor and room shape was saved.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('SQLSTATE[45000]', $exception->getMessage());
            }
        }
        $this->expectException(QueryException::class);
        DB::table('hams_location_history')->delete();
    }

    public function test_an_id_longer_than_18_digits_is_not_found_instead_of_a_server_error()
    {
        $this->member($this->property('MNL-01'));
        $huge = '99999999999999999999';

        $this->patch("/floors-and-rooms/floors/{$huge}")->assertNotFound();
        $this->delete("/floors-and-rooms/floors/{$huge}")->assertNotFound();
        $this->patch("/floors-and-rooms/rooms/{$huge}")->assertNotFound();
        $this->delete("/floors-and-rooms/rooms/{$huge}")->assertNotFound();
    }
}
