<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

/**
 * Floors and rooms shows one floor at a time (TI2-191).
 */
class HamsFloorViewTest extends TestCase
{
    use BuildsHamsRooms;

    private int $upper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
        $this->upper = $this->floor($this->property, 'Floor 12');
        DB::table('locations')->where('id', $this->upper)->update(['hams_sort_order' => 12]);
    }

    private function onFloor(int $floor, ?int $room = null): string
    {
        return route('hams.locations.index', ['floor' => $floor]).($room ? '#room-'.$room : '');
    }

    public function test_only_the_chosen_floors_rooms_are_loaded()
    {
        $this->room('1');
        $this->room('1202', floor: $this->upper);
        $this->room('1201', floor: $this->upper);
        $this->member($this->property);
        $rooms = fn (array $query) => $this->get(route('hams.locations.index', $query))->assertOk()
            ->assertSeeInOrder(['Floor 3', '1 room', 'Floor 12', '2 rooms'])->viewData('rooms')->pluck('hams_room_number')->all();

        $this->assertSame(['1'], $rooms([]), 'the first floor opens by default');
        $this->assertSame(['1201', '1202'], $rooms(['floor' => $this->upper]));
        $this->assertSame(['1'], $rooms(['floor' => 'x']));
        $this->assertSame(['1'], $rooms(['floor' => ['a']]));
    }

    public function test_go_to_room_number_opens_its_floor_and_room_or_says_it_is_not_there()
    {
        $room = $this->room('PH 1', ['hams_room_key' => 'PH1'], floor: $this->upper);
        $other = $this->property('CEB');
        $theirFloor = $this->floor($other, 'Theirs');
        $this->room('777', [], $other, $theirFloor);
        $this->member($this->property);

        $this->get(route('hams.locations.index', ['go' => ' ph1 ']))->assertRedirect($this->onFloor($this->upper, $room));
        foreach (['999', '777'] as $number) {
            $page = $this->get(route('hams.locations.index', ['go' => $number, 'floor' => $this->upper]))->assertOk()
                ->assertSee("There is no room $number in this property.")->assertSee('value="'.$number.'"', false);
            $this->assertSame($this->upper, (int) $page->viewData('floor')->id, 'the page stays on the open floor');
        }
        $this->get(route('hams.locations.index', ['floor' => $theirFloor]))->assertOk()->assertDontSee('Theirs');
    }

    public function test_a_saved_room_comes_back_into_view_and_a_refused_one_reopens_with_what_was_typed()
    {
        $room = $this->room('1201', floor: $this->upper);
        $this->room('1202', floor: $this->upper);
        $this->member($this->property, 'Property Admin');
        $edit = ['_form' => "room-$room", 'floor_id' => $this->upper, 'status' => 'in_service'];

        $this->patch(route('hams.locations.rooms.update', $room), $edit + ['name' => 'Ocean Room'])->assertRedirect($this->onFloor($this->upper, $room));
        $page = $this->get($this->onFloor($this->upper))->assertOk();
        $this->assertMatchesRegularExpression('/<tr id="room-'.$room.'">.*?role="status">Room saved\./s', $page->getContent());
        $this->assertSame(1, substr_count($page->getContent(), 'Room saved.'));

        $tooLong = str_repeat('x', 101);
        $page = $this->from($this->onFloor($this->upper))->followingRedirects()
            ->patch(route('hams.locations.rooms.update', $room), ['status' => 'out_of_service', 'name' => $tooLong] + $edit)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<dialog id="edit-room-'.$room.'"[^>]* data-open.*?value="'.$tooLong.'"\s+aria-invalid="true".*?class="error".*?<option value="out_of_service"\s+selected/s', $page);
        $this->assertSame(1, substr_count($page, $tooLong));
    }

    public function test_adding_opens_the_floor_that_was_added_to()
    {
        $this->member($this->property, 'Property Admin');
        $range = ['_form' => 'range', 'floor_id' => $this->upper, 'from' => 1201, 'to' => 1203, 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'];

        $this->post(route('hams.locations.floors.store'), ['name' => 'Rooftop', 'sort_order' => 20])
            ->assertRedirect($this->onFloor((int) DB::table('locations')->where('name', 'Rooftop')->value('id')));
        $this->post(route('hams.locations.rooms.store'), ['floor_id' => $this->upper, 'number' => '1200', 'type' => 'guest_room', 'room_class_id' => 'usual:Standard'])
            ->assertRedirect($this->onFloor($this->upper, (int) DB::table('locations')->where('hams_room_key', '1200')->value('id')));
        $this->assertSame($this->upper, (int) $this->post(route('hams.locations.rooms.range'), $range)->assertOk()->viewData('floor')->id);
        $this->post(route('hams.locations.rooms.range'), $range + ['confirm' => 1])->assertRedirect($this->onFloor($this->upper));

        // A range refused on the preview page comes back with its message instead of an error page.
        $page = $this->from(route('hams.locations.rooms.range'))->followingRedirects()->post(route('hams.locations.rooms.range'), ['to' => 1900] + $range)
            ->assertOk()->assertSee('Add at most 200 rooms at a time.');
        $this->assertSame($this->upper, (int) $page->viewData('floor')->id);
    }

    public function test_the_asset_count_opens_the_rooms_assets_in_the_list_the_role_can_open()
    {
        $room = $this->room('101');
        $empty = $this->room('102');
        $this->asset($room, 'TV-1');
        $this->asset($room, 'MB-1', ['model_id' => $this->minibar]);

        foreach (['Property Admin' => 'hams.assets.index', 'Staff' => 'hams.assets.rooms', 'Maintenance Personnel' => 'hams.assets.rooms'] as $role => $list) {
            $this->member($this->property, $role);
            $this->get(route('hams.locations.index'))->assertOk()->assertSee('href="'.route($list, ['room' => $room]).'"', false)
                ->assertSee('2 assets in room 101')->assertDontSee(route($list, ['room' => $empty]));
            $this->get(route($list, ['room' => $room]))->assertOk()->assertSee('TV-1');
        }
    }
}
