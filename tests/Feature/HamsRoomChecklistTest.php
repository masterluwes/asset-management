<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

class HamsRoomChecklistTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
    }

    public function test_the_checklist_lists_every_active_asset_of_the_room_by_area_type_then_tag(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $otherRoom = $this->room('302');
        $this->asset($room, 'TV-10');
        $this->asset($room, 'TV-9');
        $this->asset($room, 'MB-1', ['model_id' => $this->minibar, 'hams_old_label' => 'OLD-77']);
        $this->asset($room, 'TV-1', ['status_id' => $this->retired]);
        $this->asset($room, 'TV-2', ['deleted_at' => now()]);
        $this->asset($otherRoom, 'TV-3');

        $response = $this->followingRedirects()->open($room)->assertOk();

        $response->assertSeeInOrder(['Minibar', 'MB-1', 'Dometic Mini', 'OLD-77', 'Television 1 of 2', 'TV-9', 'Television 2 of 2', 'TV-10']);
        $response->assertDontSee('TV-1<')->assertDontSee('TV-2')->assertDontSee('TV-3');
    }

    public function test_the_checklist_remembers_the_assets_it_loaded(): void
    {
        $user = $this->member($this->property);
        $room = $this->room('301');
        $second = $this->asset($room, 'TV-2');
        $first = $this->asset($room, 'TV-1');

        $this->open($room)->assertRedirect();

        $checklist = DB::table('hams_room_checklists')->sole();
        $this->assertSame([$first, $second], json_decode($checklist->asset_ids, true));
        $this->assertSame($user->id, (int) $checklist->opened_by);
        $this->assertSame($room, (int) $checklist->room_id);
    }

    public function test_an_empty_room_says_so_and_offers_nothing_to_submit(): void
    {
        $this->member($this->property);

        $this->followingRedirects()->open($this->room('301'))->assertOk()->assertSee('No assets in this room');
    }

    public function test_the_room_picker_shows_last_inspected_and_due_and_greys_out_of_service_rooms(): void
    {
        $this->member($this->property);
        $never = $this->furnishedRoom('301');
        $recent = $this->furnishedRoom('302');
        $overdue = $this->furnishedRoom('303');
        $closed = $this->furnishedRoom('304', ['hams_out_of_service' => true]);
        $this->room('305', ['deleted_at' => now()]);
        $this->inspected($recent, now()->subDays(3));
        $this->inspected($overdue, now()->subDays(31));

        $page = $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->assertOk()
            ->assertSee('Out of service')->assertDontSee('action="'.route('hams.inspections.open', $closed).'"', false);
        $rooms = $page->viewData('rooms')->keyBy('id');

        $this->assertSame([$never, $recent, $overdue, $closed], $rooms->keys()->all());
        $this->assertFalse($rooms[$closed]->due);
        $this->assertSame(2, $page->viewData('dueByFloor')[$this->floor]);
        $this->assertTrue($rooms[$never]->due);
        $this->assertNull($rooms[$never]->last_inspected_at);
        $this->assertFalse($rooms[$recent]->due);
        $this->assertTrue($rooms[$overdue]->due);
    }

    public function test_go_to_room_number_opens_that_rooms_floor_and_marks_the_room(): void
    {
        $this->member($this->property);
        $this->room('301');
        $upstairs = $this->floor($this->property, '5');
        $wanted = $this->room('502', [], null, $upstairs);
        $this->room('G-01', ['hams_room_key' => 'G-01']);
        $other = $this->property('CEB');
        $this->room('777', ['hams_out_of_service' => true], $other, $this->floor($other, '7'));

        $response = $this->get(route('hams.inspections.index', ['room' => ' 502 ']))->assertOk();
        $this->assertSame($upstairs, $response->viewData('floor')->id);
        $response->assertSeeInOrder(['id="found-room"', 'action="'.route('hams.inspections.open', $wanted).'"'], false)->assertDontSee('There is no room');

        $this->get(route('hams.inspections.index', ['room' => 'g-01']))->assertOk()->assertSee('id="found-room"', false)->assertDontSee('There is no room');

        // Another property's room is not found, and its state is not told either.
        foreach (['777', '999'] as $number) {
            $this->get(route('hams.inspections.index', ['room' => $number]))->assertOk()
                ->assertSee("There is no room $number in this property.")->assertDontSee('id="found-room"', false)->assertDontSee('out of service');
        }
        $this->get(route('hams.inspections.index', ['room' => ['502']]))->assertOk()->assertDontSee('There is no room');
        // A search box, so not a required field: an empty search just shows the floors.
        $this->get(route('hams.inspections.index', ['room' => '']))->assertOk()->assertDontSee('There is no room')->assertDontSee('name="room" maxlength="20" required', false);
    }

    public function test_go_to_an_out_of_service_room_says_so_instead_of_no_room(): void
    {
        $this->member($this->property);
        $upstairs = $this->floor($this->property, '5');
        $closed = $this->room('503', ['hams_out_of_service' => true], null, $upstairs);

        $page = $this->get(route('hams.inspections.index', ['room' => '503']))->assertOk()
            ->assertSee('Room 503 is out of service')->assertSee('id="found-room"', false)
            ->assertDontSee('There is no room')->assertDontSee('action="'.route('hams.inspections.open', $closed).'"', false);
        $this->assertSame($upstairs, $page->viewData('floor')->id);
    }

    public function test_a_room_without_assets_is_not_due_anywhere(): void
    {
        $this->member($this->property, 'Property Admin');
        $this->room('301');
        // Only a retired asset, and an asset of another property that wrongly points here, are nothing to inspect.
        $this->asset($this->room('302'), 'TV-1', ['status_id' => $this->retired]);
        $this->asset($this->room('303'), 'TV-2', ['company_id' => $this->property('CEB')]);

        $page = $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->assertOk()->assertSee('No assets yet');
        $this->assertSame([false, false, false], $page->viewData('rooms')->pluck('due')->all());
        $this->assertTrue($page->viewData('dueByFloor')->isEmpty());
        $page->assertDontSee('Every room is up to date.');
        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee('No assets yet')->assertDontSee('Every room is up to date.')->viewData('dashboard');
        $this->assertSame([3, 0], [$dashboard['roomCount'], $dashboard['dueCount']]);
    }

    public function test_due_rooms_are_overdue_first_then_never_inspected_each_by_floor_and_room_number(): void
    {
        $this->member($this->property, 'Property Admin');
        $ground = $this->floor($this->property, 'Ground');
        DB::table('locations')->where('id', $ground)->update(['hams_sort_order' => 0]);
        $this->furnishedRoom('1001');
        $this->furnishedRoom('301');
        $this->furnishedRoom('G-02', [], null, $ground);
        foreach (['1002' => 40, '302' => 31] as $number => $days) {
            $this->inspected($this->furnishedRoom((string) $number), now()->subDays($days));
        }
        $this->inspected($this->furnishedRoom('G-01', [], null, $ground), now()->subDays(35));
        $order = ['G-01', '302', '1002', 'G-02', '301', '1001'];

        // Without a floor chosen, the next room is the first of that order, and its floor is shown. After a room, it is the next door on that floor.
        $this->assertSame('G-01', $this->get(route('hams.inspections.index'))->viewData('next')->hams_room_number);
        $this->assertSame('301', $this->get(route('hams.inspections.index', ['floor' => $this->floor, 'after' => $this->room('300')]))->viewData('next')->hams_room_number);
        $this->assertSame(array_slice($order, 0, 5), $this->get(route('hams.workspace'))->viewData('dashboard')['dueRooms']->pluck('hams_room_number')->all());
    }

    public function test_a_floor_lists_only_its_due_rooms_and_the_total_matches_the_dashboard(): void
    {
        $this->member($this->property, 'Property Admin');
        $never = $this->furnishedRoom('301');
        $this->inspected($this->furnishedRoom('302'), now()->subDays(3));
        $overdue = $this->furnishedRoom('303');
        $this->inspected($overdue, now()->subDays(31));
        $this->furnishedRoom('304', ['hams_out_of_service' => true]);
        // Only a floor named by its number gets the word Floor: "Floor 3" is not doubled and Ground stays Ground.
        $fifth = $this->furnishedRoom('501', [], null, $this->floor($this->property, '5'));
        $ground = $this->furnishedRoom('G01', [], null, $this->floor($this->property, 'Ground'));
        $other = $this->property('CEB');
        $this->furnishedRoom('101', [], $other, $this->floor($other, '1'));

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->viewData('dashboard');
        $response = $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->assertOk();

        $this->assertSame([$never, $overdue], $response->viewData('rooms')->where('due', true)->pluck('id')->values()->all());
        $this->assertSame($dashboard['dueCount'], $response->viewData('dueByFloor')->sum());
        $response->assertSee(['4 rooms due, 1 of them overdue', 'Due on Floor 3', '1 day overdue', 'Floor 5', 'Ground'])->assertDontSee('Floor Ground');

        $this->inspected($never, now());
        $this->inspected($overdue, now());
        $this->inspected($fifth, now());
        $this->inspected($ground, now());
        $this->get(route('hams.inspections.index'))->assertSee('Every room is up to date.');
    }

    public function test_the_checklist_shows_how_many_assets_are_checked(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $this->asset($room, 'TV-2');
        $this->asset($room, 'TV-3');

        $this->followingRedirects()->open($room)->assertSee('0 of 3 checked')->assertSee('data-template=":checked of :total checked"', false);
        // After a refused submit the answers come back, and so does the count.
        $checklist = DB::table('hams_room_checklists')->latest('id')->value('id');
        $this->followingRedirects()->post(route('hams.inspections.submit', $checklist), ['results' => [$tv => 'working']])->assertSee('1 of 3 checked');
    }

    public function test_the_property_admin_can_change_the_inspection_interval(): void
    {
        $this->member($this->property, 'Property Admin');
        $room = $this->furnishedRoom('301');
        $this->inspected($room, now()->subDays(10));

        $this->patch(route('hams.inspections.interval'), ['interval' => 7])->assertRedirect();

        $this->assertSame(7, (int) DB::table('companies')->where('id', $this->property)->value('hams_inspection_interval_days'));
        $this->assertTrue($this->get(route('hams.inspections.index', ['floor' => $this->floor]))->viewData('rooms')->first()->due);
        $this->patch(route('hams.inspections.interval'), ['interval' => 0])->assertSessionHasErrors('interval');

        // A list instead of a number is refused, and the page still opens with the saved interval.
        $this->from(route('hams.inspections.index'))->patch(route('hams.inspections.interval'), ['interval' => [7, 8]])
            ->assertSessionHasErrors('interval');
        $this->get(route('hams.inspections.index'))->assertOk()->assertSee('value="7"', false);
    }

    public function test_staff_cannot_change_the_inspection_interval(): void
    {
        $this->member($this->property);

        $this->patch(route('hams.inspections.interval'), ['interval' => 7])->assertForbidden();
        $this->assertSame(30, (int) DB::table('companies')->where('id', $this->property)->value('hams_inspection_interval_days'));
    }

    public function test_a_warning_names_who_opened_the_same_room_in_the_last_30_minutes(): void
    {
        $room = $this->room('301');
        $this->member($this->property, 'Staff', 'Ben');
        $this->open($room);
        $this->open($room);
        DB::table('hams_room_checklists')->insert(['company_id' => $this->property, 'room_id' => $room, 'opened_by' => 999,
            'opened_by_name' => 'Old Opener', 'asset_ids' => '[]', 'opened_at' => now()->subMinutes(45)]);

        $this->member($this->property, 'Staff', 'Ana');

        $response = $this->followingRedirects()->open($room)->assertOk()->assertSee('Ben Cruz')->assertDontSee('Old Opener');
        // Ben opened it twice but is named once.
        $this->assertSame(1, substr_count($response->getContent(), 'Ben Cruz'));
    }

    public function test_out_of_service_and_other_property_rooms_cannot_be_opened(): void
    {
        $this->member($this->property);
        $otherProperty = $this->property('CEB');
        $foreignRoom = $this->room('301', [], $otherProperty, $this->floor($otherProperty, 'Floor 1'));

        $this->open($this->room('309', ['hams_out_of_service' => true]))->assertNotFound();
        $this->open($foreignRoom)->assertNotFound();
        $this->assertDatabaseCount('hams_room_checklists', 0);
    }

    public function test_a_checklist_opened_by_someone_else_cannot_be_viewed(): void
    {
        $this->member($this->property, 'Staff', 'Ben');
        $this->open($this->room('301'));
        $checklist = DB::table('hams_room_checklists')->value('id');

        $this->member($this->property, 'Staff', 'Ana');

        $this->get(route('hams.inspections.checklist', $checklist))->assertNotFound();
    }

    public function test_maintenance_personnel_cannot_open_room_checklists(): void
    {
        $this->member($this->property, 'Maintenance Personnel');
        $room = $this->room('301');

        $this->get(route('hams.inspections.index'))->assertForbidden();
        $this->open($room)->assertForbidden();
    }

    public function test_the_property_admin_can_open_a_room_checklist(): void
    {
        $this->member($this->property, 'Property Admin');

        $this->open($this->room('301'))->assertRedirect();
        $this->assertDatabaseCount('hams_room_checklists', 1);
    }
}
