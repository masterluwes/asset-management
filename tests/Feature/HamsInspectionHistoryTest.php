<?php

namespace Tests\Feature;

use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

class HamsInspectionHistoryTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        // The times below are UTC, as on the real server, whatever zone the test environment uses.
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');
        $this->setUpHamsRooms();
    }

    /**
     * Inspects a room through the real open and submit screens.
     *
     * @param  array<int, string>  $results  result per asset id
     * @param  array<int, string>  $notes  note per asset id
     */
    private function inspect(int $room, array $results, array $notes = []): int
    {
        $this->open($room);
        $checklist = DB::table('hams_room_checklists')->latest('id')->value('id');
        $this->post(route('hams.inspections.submit', $checklist), ['results' => $results, 'notes' => $notes]);

        return (int) DB::table('hams_inspections')->where('checklist_id', $checklist)->value('id');
    }

    public function test_a_rooms_past_inspections_are_listed_newest_first_with_inspector_time_and_counts(): void
    {
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $minibar = $this->asset($room, 'MB-1', ['model_id' => $this->minibar]);
        $this->member($this->property, 'Staff', 'Ben');
        $this->travelTo(now()->setDate(2026, 11, 2)->setTime(1, 5));
        $older = $this->inspect($room, [$tv => 'working', $minibar => 'working']);
        $this->member($this->property, 'Staff', 'Ana');
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(6, 30));
        $newer = $this->inspect($room, [$tv => 'defective', $minibar => 'missing']);

        $response = $this->get(route('hams.inspections.history', $room))->assertOk();

        $this->assertSame([$newer, $older], $response->viewData('inspections')->pluck('id')->all());
        $first = $response->viewData('inspections')->first();
        $this->assertSame([0, 1, 1], [(int) $first->working, (int) $first->defective, (int) $first->missing]);
        $response->assertSeeInOrder(['Dec 1, 2026', '2:30 PM', 'Ana Cruz', 'Nov 2, 2026', '9:05 AM', 'Ben Cruz']);
    }

    public function test_the_list_has_a_date_range_filter_and_paging(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        foreach (range(1, 22) as $day) {
            DB::table('hams_inspections')->insert(['company_id' => $this->property, 'room_id' => $room, 'checklist_id' => $day,
                'inspector_id' => 1, 'inspector_name' => 'Someone', 'inspector_role' => 'staff', 'submitted_at' => sprintf('2026-10-%02d 08:00:00', $day)]);
        }

        $this->assertCount(20, $this->get(route('hams.inspections.history', $room))->viewData('inspections'));
        $this->assertCount(2, $this->get(route('hams.inspections.history', [$room, 'page' => 2]))->viewData('inspections'));
        $filtered = $this->get(route('hams.inspections.history', [$room, 'from' => '2026-10-05', 'to' => '2026-10-07']))->viewData('inspections');
        $this->assertSame(['2026-10-07 08:00:00', '2026-10-06 08:00:00', '2026-10-05 08:00:00'], $filtered->pluck('submitted_at')->all());

        // A bad range goes back to the page with the error shown.
        $this->followingRedirects()->from(route('hams.inspections.history', $room))
            ->get(route('hams.inspections.history', [$room, 'from' => '2026-10-07', 'to' => '2026-10-05']))
            ->assertOk()->assertSee('class="feedback error" role="alert"', false);
    }

    public function test_the_detail_shows_every_result_and_note_as_recorded_with_a_note_when_an_asset_moved_or_retired(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $moved = $this->asset($room, 'TV-1');
        $retired = $this->asset($room, 'TV-2');
        $stayed = $this->asset($room, 'MB-1', ['model_id' => $this->minibar]);
        $inspection = $this->inspect($room, [$moved => 'working', $retired => 'working', $stayed => 'working'], [$stayed => 'Door sticks']);
        DB::table('assets')->where('id', $moved)->update(['location_id' => $this->room('305'), 'asset_tag' => 'TV-1-NEW']);
        DB::table('assets')->where('id', $retired)->update(['status_id' => $this->retired]);

        $this->get(route('hams.inspections.show', $inspection))->assertOk()
            ->assertSee('TV-1')->assertDontSee('TV-1-NEW')
            ->assertSee('Samsung 43"')->assertSee('Door sticks')
            ->assertSee('Now in Room 305')->assertSee('Now retired');
    }

    public function test_the_detail_shows_the_floor_as_recorded_after_a_rename(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $inspection = $this->inspect($room, [$this->asset($room, 'TV-1') => 'working']);
        DB::table('locations')->where('id', $this->floor)->update(['name' => 'Floor 3 East']);

        $this->get(route('hams.inspections.show', $inspection))->assertOk()
            ->assertSee('Room 301 inspection')->assertSee('Floor 3')->assertDontSee('Floor 3 East');
    }

    public function test_each_result_shows_the_previous_result_and_new_defective_or_missing_come_first(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $unchanged = $this->asset($room, 'AA-1');
        $nowDefective = $this->asset($room, 'ZZ-1');
        $nowWorking = $this->asset($room, 'BB-1');
        $this->inspect($room, [$unchanged => 'working', $nowDefective => 'working', $nowWorking => 'missing']);
        $latest = $this->inspect($room, [$unchanged => 'working', $nowDefective => 'defective', $nowWorking => 'working']);

        $results = $this->get(route('hams.inspections.show', $latest))->assertOk()->viewData('results');

        $this->assertSame(['ZZ-1', 'BB-1', 'AA-1'], $results->pluck('asset_tag')->all());
        $this->assertSame(['working', 'missing', 'working'], $results->pluck('previous')->all());
        $this->assertSame([true, true, false], $results->pluck('changed')->all());
    }

    public function test_past_inspections_have_no_edit_or_delete(): void
    {
        $this->member($this->property, 'Property Admin');
        $room = $this->room('301');
        $inspection = $this->inspect($room, [$this->asset($room, 'TV-1') => 'working']);

        $this->get(route('hams.inspections.show', $inspection))->assertOk()->assertDontSee('Edit')->assertDontSee('Delete');
        $this->patch(route('hams.inspections.show', $inspection))->assertStatus(405);
        $this->delete(route('hams.inspections.show', $inspection))->assertStatus(405);
    }

    public function test_an_inspector_whose_access_was_revoked_still_shows_by_name(): void
    {
        $inspector = $this->member($this->property, 'Staff', 'Ben');
        $room = $this->room('301');
        $inspection = $this->inspect($room, [$this->asset($room, 'TV-1') => 'working']);
        $inspector->delete();

        $this->member($this->property, 'Property Admin');

        $this->get(route('hams.inspections.history', $room))->assertSee('Ben Cruz');
        $this->get(route('hams.inspections.show', $inspection))->assertSee('Ben Cruz');
    }

    public function test_another_propertys_inspection_is_not_found_and_maintenance_is_refused(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $inspection = $this->inspect($room, [$this->asset($room, 'TV-1') => 'working']);

        $otherProperty = $this->property('CEB');
        $this->member($otherProperty);
        $this->get(route('hams.inspections.show', $inspection))->assertNotFound();
        $this->get(route('hams.inspections.history', $room))->assertNotFound();

        $this->member($this->property, 'Maintenance Personnel');
        $this->get(route('hams.inspections.show', $inspection))->assertForbidden();
        $this->get(route('hams.inspections.history', $room))->assertForbidden();
    }

    public function test_opening_another_propertys_inspection_pages_is_logged(): void
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $this->member($this->property);
        $room = $this->room('301');
        $inspection = $this->inspect($room, [$this->asset($room, 'TV-1') => 'working']);
        $this->open($room);
        $checklist = (int) DB::table('hams_room_checklists')->latest('id')->value('id');

        $intruder = $this->member($this->property('CEB'));
        $this->get(route('hams.inspections.show', 999999))->assertNotFound();
        $this->assertCount(0, $securityLog->getRecords());

        $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->assertOk();
        $this->open($room)->assertNotFound();
        $this->get(route('hams.inspections.checklist', $checklist))->assertNotFound();
        $this->get(route('hams.inspections.history', $room))->assertNotFound();
        $this->get(route('hams.inspections.show', $inspection))->assertNotFound();

        $logged = fn (string $model, int $id) => $securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Blocked cross-property request'
            && $record->context['user_id'] === $intruder->id && $record->context['model'] === $model && $record->context['ids'] === [$id]);
        $this->assertTrue($logged(Location::class, $this->floor));
        $this->assertTrue($logged(Location::class, $room));
        $this->assertTrue($logged('hams_room_checklists', $checklist));
        $this->assertTrue($logged('hams_inspections', $inspection));
        $this->assertCount(5, $securityLog->getRecords());
    }

    public function test_an_id_longer_than_18_digits_is_not_found_instead_of_a_server_error(): void
    {
        $this->member($this->property);
        $huge = '99999999999999999999';

        $this->get("/inspections/{$huge}")->assertNotFound();
        $this->get("/inspections/checklists/{$huge}")->assertNotFound();
        $this->post("/inspections/checklists/{$huge}")->assertNotFound();
        $this->post("/inspections/rooms/{$huge}")->assertNotFound();
        $this->get("/inspections/rooms/{$huge}/history")->assertNotFound();
    }
}
