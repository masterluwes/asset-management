<?php

namespace Tests\Feature;

use App\Http\Controllers\HamsAssetRecordController;
use App\Http\Controllers\HamsInspectionController;
use App\Models\Statuslabel;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

class HamsDashboardTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
    }

    public function test_a_new_property_shows_its_other_figures_at_zero_and_every_room_as_not_inspected(): void
    {
        $this->furnishedRoom('301');
        $this->furnishedRoom('302');
        $this->member($this->property, 'Property Admin');

        $dashboard = $this->get(route('hams.workspace'))->assertOk()
            ->assertSee('property-dashboard', false)->assertSee('Not inspected yet')->assertSee('No activity yet.')
            ->viewData('dashboard');

        $this->assertSame([2, 2, 2, 0, 0, 0], [$dashboard['assetCount'], $dashboard['roomCount'], $dashboard['dueCount'],
            $dashboard['overdueCount'], $dashboard['defectCount'], $dashboard['inRepairCount']]);
    }

    public function test_figures_fill_in_from_inspections_and_asset_statuses(): void
    {
        $fresh = $this->room('301');
        $late = $this->furnishedRoom('302');
        $tv = $this->asset($fresh, 'TV-1');
        $broken = $this->asset($fresh, 'TV-2', ['status_id' => Statuslabel::factory()->create(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0])->id]);
        $other = $this->property('CEB');
        $this->asset($this->room('101', [], $other, $this->floor($other, 'Floor 1')), 'TV-3', ['company_id' => $other]);
        $this->inspected($late, now()->subDays(40)->toDateTimeString());
        $this->member($this->property, 'Property Admin', 'Mara');
        // Through the real checklist, so the defect comes from a submitted inspection.
        $this->open($fresh);
        $this->post(route('hams.inspections.submit', DB::table('hams_room_checklists')->latest('id')->value('id')), ['results' => [$tv => 'defective', $broken => 'working']]);

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee('Mara Cruz inspected Room 301')->viewData('dashboard');

        $this->assertSame([3, 1, 1, 1, 1], [$dashboard['assetCount'], $dashboard['dueCount'], $dashboard['overdueCount'],
            $dashboard['defectCount'], $dashboard['inRepairCount']]);
        $this->assertSame(['302'], $dashboard['dueRooms']->pluck('hams_room_number')->all());

        // Inspect opens that room's checklist (a POST, like the room list), not its floor.
        $this->get(route('hams.workspace'))->assertSee('action="'.route('hams.inspections.open', $late).'"', false)
            ->assertDontSee(route('hams.inspections.index', ['floor' => $this->floor]));
        // The room list tells a room with a broken TV from a healthy one.
        $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->assertOk()->assertSeeInOrder(['Up to date', '301', '1 defective'])->assertDontSee('missing');
    }

    public function test_a_room_shows_each_assets_latest_problem_and_drops_fixed_moved_and_retired_ones(): void
    {
        $room = $this->room('301');
        $healthy = $this->room('302');
        [$tv, $minibar, $lamp, $safe] = [$this->asset($room, 'TV-1'), $this->asset($room, 'MB-1'), $this->asset($room, 'LP-1'), $this->asset($room, 'SF-1')];
        $this->member($this->property, 'Property Admin');
        $submit = function (array $results) use ($room) {
            $this->open($room);
            $this->post(route('hams.inspections.submit', DB::table('hams_room_checklists')->latest('id')->value('id')), ['results' => $results])->assertSessionHasNoErrors();
        };
        $submit([$tv => 'defective', $minibar => 'missing', $lamp => 'defective', $safe => 'defective']);
        // The lamp is fixed at the next inspection; the safe moves out and nothing else changes.
        $submit([$tv => 'defective', $minibar => 'missing', $lamp => 'working', $safe => 'defective']);
        DB::table('assets')->where('id', $safe)->update(['location_id' => $healthy]);

        $rooms = HamsInspectionController::rooms($this->property, $this->floor, 30)->keyBy('hams_room_number');
        $this->assertSame(['defective' => 1, 'missing' => 1], $rooms['301']->problems);
        $this->assertSame(['defective' => 1], $rooms['302']->problems, 'the safe brings its latest result along');
        $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->assertSee('1 defective, 1 missing');

        DB::table('assets')->where('id', $tv)->update(['status_id' => $this->retired]);
        $this->assertSame(['missing' => 1], HamsInspectionController::rooms($this->property, $this->floor, 30)->firstWhere('hams_room_number', '301')->problems);
    }

    public function test_a_hotel_with_no_rooms_says_so_and_links_to_floors_and_rooms(): void
    {
        $this->member($this->property, 'Property Admin');

        $this->get(route('hams.workspace'))->assertOk()->assertSee('No rooms yet.')->assertSee(route('hams.locations.index'))
            ->assertDontSee('Every room is up to date.');
    }

    public function test_every_asset_history_action_reads_as_a_sentence_on_the_dashboard_and_as_words_in_history(): void
    {
        // hams/assets.actions lists every action written to the asset history.
        foreach (array_keys(trans('hams/assets.actions')) as $action) {
            $this->assertTrue(trans()->has('hams/dashboard.activity.'.$action), "No dashboard text for '$action'");
        }

        $tv = $this->asset($this->room('301'), 'AUR-IT-TV-0002');
        $admin = $this->member($this->property, 'Property Admin');
        DB::table('hams_asset_history')->insert(['company_id' => $this->property, 'asset_id' => $tv, 'actor_id' => $admin->id, 'actor_name' => 'Ana Cruz',
            'role' => 'Staff', 'action' => 'file_added', 'created_at' => now()]);

        $this->get(route('hams.workspace'))->assertSee('Ana Cruz added a file to AUR-IT-TV-0002')->assertDontSee('hams/dashboard.activity');
        $this->get(route('hams.history.index'))->assertOk()->assertSee('File added')->assertDontSee('File_added');
    }

    public function test_a_file_added_to_an_asset_reads_as_a_sentence_and_has_a_plain_name_in_history(): void
    {
        $asset = $this->asset($this->room('301'), 'TV-1');
        $this->member($this->property, 'Property Admin', 'Mara');
        HamsAssetRecordController::record($this->property, $asset, 'file_added', ['File' => ['old' => null, 'new' => 'manual.pdf']], null, null);

        $this->get(route('hams.workspace'))->assertOk()->assertSee('added a file to TV-1')->assertDontSee('file_added');
        $this->get(route('hams.history.index'))->assertOk()->assertSee('File added')->assertDontSee('File_added');
    }

    public function test_staff_see_the_rooms_due_and_only_links_they_may_open(): void
    {
        $room = $this->room('301');
        $this->asset($room, 'TV-1');
        $this->asset($room, 'TV-2', ['status_id' => $this->retired]);
        $this->asset($room, 'TV-3', ['location_id' => null]);
        $this->member($this->property, 'Staff');

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee('property-dashboard', false)
            ->assertSee('Rooms due for inspection')->assertSee('action="'.route('hams.inspections.open', $room).'"', false)
            ->assertSee(route('hams.assets.rooms'))->assertDontSee('href="'.route('hams.assets.index').'"', false)
            ->assertDontSee('Register asset')->assertDontSee('Assets for repair')->viewData('dashboard');

        // Not the retired one, and not the one outside a room: the same number as their asset list.
        $this->assertSame(1, $dashboard['assetCount']);
        $this->get(route('hams.assets.rooms'))->assertSee('1 asset');
    }

    public function test_the_newest_problems_come_first_and_the_oldest_age_stays_the_oldest(): void
    {
        $other = $this->property('CEB');
        $foreign = $this->asset($this->room('101', [], $other, $this->floor($other, 'Floor 1')), 'CEB-TV', ['company_id' => $other]);
        foreach (['TV-OLD' => 20, 'TV-NEW' => 1, 'TV-MID' => 9] as $tag => $days) {
            $room = $this->room($tag);
            $this->defect($this->asset($room, $tag), $room, $this->property, $days);
        }
        $this->defect($foreign, 1, $other, 0);
        $this->member($this->property, 'Maintenance Personnel');

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee('Oldest 2 weeks')->viewData('dashboard');

        $this->assertSame(['TV-NEW', 'TV-MID', 'TV-OLD'], $dashboard['defectAssets']->pluck('asset_tag')->all());
    }

    private function defect(int $asset, int $room, int $property, int $daysAgo): void
    {
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $property, 'room_id' => $room, 'checklist_id' => ++$this->nextChecklistId,
            'inspector_id' => 1, 'inspector_name' => 'Someone', 'inspector_role' => 'staff', 'submitted_at' => now()->subDays($daysAgo)]);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $property, 'asset_id' => $asset, 'result' => 'defective',
            'asset_tag' => 'TAG', 'model_name' => 'TV', 'room_number' => '1', 'floor_name' => '1', 'created_at' => now()]);
    }

    public function test_maintenance_see_the_assets_for_repair_and_the_problems_found(): void
    {
        $room = $this->room('301');
        $repair = Statuslabel::factory()->create(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0])->id;
        $broken = $this->asset($room, 'TV-1', ['status_id' => $repair]);
        $missing = $this->asset($room, 'TV-2');
        $other = $this->property('CEB');
        $this->asset($this->room('101', [], $other, $this->floor($other, 'Floor 1')), 'CEB-TV', ['company_id' => $other, 'status_id' => $repair]);
        $this->member($this->property, 'Staff');
        $this->open($room);
        $this->post(route('hams.inspections.submit', DB::table('hams_room_checklists')->latest('id')->value('id')), ['results' => [$broken => 'working', $missing => 'missing']]);
        $this->member($this->property, 'Maintenance Personnel', 'Ben');

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee('Assets for repair')
            ->assertSee(route('hams.assets.show', $broken))->assertSee('Problems found in rooms')
            // They have no inspections and no history to open.
            ->assertDontSee('Rooms due for inspection')->assertDontSee('Recent activity')->assertDontSee(route('hams.history.index').'"', false)
            ->viewData('dashboard');

        $this->assertSame(['TV-1'], $dashboard['repairAssets']->pluck('asset_tag')->all());
        $this->assertSame([['TV-2', 'missing']], $dashboard['defectAssets']->map(fn ($asset) => [$asset->asset_tag, $asset->condition])->all());
        $this->get(route('hams.assets.rooms', ['status' => $dashboard['inRepairStatusId']]))->assertOk()->assertSee('TV-1')->assertDontSee('TV-2');
    }
}
