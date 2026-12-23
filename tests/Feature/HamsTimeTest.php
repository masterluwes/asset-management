<?php

namespace Tests\Feature;

use App\Helpers\HamsTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

/**
 * HAMS pages show Manila time while the database keeps UTC (TI2-33).
 */
class HamsTimeTest extends TestCase
{
    use BuildsHamsRooms;

    private int $room;

    protected function setUp(): void
    {
        parent::setUp();
        // As on the real server, whatever zone the test environment uses.
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');
        $this->setUpHamsRooms();
        $this->room = $this->room('301');
    }

    /** Travels to a moment given in Manila time. */
    private function atManila(string $moment): void
    {
        $this->travelTo(Carbon::parse($moment, 'Asia/Manila')->setTimezone('UTC'));
    }

    private function roomEntry(string $manila, string $action): void
    {
        DB::table('hams_location_history')->insert(['company_id' => $this->property, 'location_id' => $this->room, 'actor_id' => 1,
            'actor_name' => 'admin', 'role' => 'Property Admin', 'action' => $action,
            'created_at' => Carbon::parse($manila, 'Asia/Manila')->setTimezone('UTC')]);
    }

    public function test_history_shows_manila_time_and_names_the_zone()
    {
        $this->atManila('2026-12-24 08:00');
        $this->roomEntry('2026-12-24 00:30', 'Room renamed');
        $this->assertDatabaseHas('hams_location_history', ['action' => 'Room renamed', 'created_at' => '2026-12-23 16:30:00']);
        $this->member($this->property, 'Property Admin');

        $this->get(route('hams.history.index'))->assertOk()
            ->assertSee('Times are shown in Manila time.')->assertSeeInOrder(['Dec 24, 2026', '12:30 AM', 'Room renamed'])->assertDontSee('PST');
        $this->get(route('hams.locations.index'))->assertOk()->assertSee('Dec 24, 2026 12:30 AM');
    }

    public function test_history_dates_follow_the_manila_day_around_midnight()
    {
        $this->atManila('2026-12-24 08:00');
        $this->roomEntry('2026-12-23 23:30', 'Room renamed');
        $this->roomEntry('2026-12-24 00:30', 'Room class changed');
        $this->member($this->property, 'Property Admin');
        $times = fn (array $filters) => $this->get(route('hams.history.index', $filters))->assertOk()->viewData('rows')->map(fn ($row) => $row['date'].' '.$row['time'])->all();

        $this->assertSame(['Dec 23, 2026 11:30 PM'], $times(['from' => '2026-12-23', 'to' => '2026-12-23']));
        $this->assertSame(['Dec 24, 2026 12:30 AM'], $times(['from' => '2026-12-24', 'to' => '2026-12-24']));
    }

    public function test_past_inspections_show_and_filter_by_the_manila_day()
    {
        foreach (['2026-12-23 23:30', '2026-12-24 00:30'] as $checklist => $manila) {
            DB::table('hams_inspections')->insert(['company_id' => $this->property, 'room_id' => $this->room, 'checklist_id' => $checklist + 1,
                'inspector_id' => 1, 'inspector_name' => 'Someone', 'inspector_role' => 'staff',
                'submitted_at' => Carbon::parse($manila, 'Asia/Manila')->setTimezone('UTC')]);
        }
        $this->member($this->property);

        $this->get(route('hams.inspections.history', [$this->room, 'from' => '2026-12-24', 'to' => '2026-12-24']))->assertOk()
            ->assertSee('12:30 AM')->assertDontSee('11:30 PM');
        $this->get(route('hams.inspections.history', [$this->room, 'from' => '2026-12-23', 'to' => '2026-12-23']))->assertOk()
            ->assertSee('11:30 PM')->assertDontSee('12:30 AM');
    }

    public function test_today_is_the_manila_day_so_it_can_be_picked_right_after_midnight()
    {
        // Still Dec 23 in UTC.
        $this->atManila('2026-12-24 00:30');
        $asset = $this->asset($this->room, 'TV-1');
        $this->member($this->property, 'Property Admin');

        $this->get(route('hams.workspace'))->assertOk()->assertSee('Thursday, December 24');
        $this->get("/asset-registry/$asset/retire")->assertOk()->assertSee('max="2026-12-24"', false);
        $retire = fn (string $day) => $this->post("/asset-registry/$asset/retire", ['reason' => 'broken', 'retired_on' => $day]);
        $retire('2026-12-24')->assertSessionDoesntHaveErrors('retired_on');
        $retire('2026-12-25')->assertSessionHasErrors('retired_on');
    }

    public function test_a_plain_date_never_moves_to_another_day()
    {
        $this->assertSame('Mar 14, 2026', HamsTime::day('2026-03-14'));
        $this->assertSame('Mar 14, 2026', HamsTime::day('2026-03-14 00:00:00'));
        $this->assertSame('—', HamsTime::dateTime(null));
    }
}
