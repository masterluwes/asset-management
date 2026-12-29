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

    /** @return array<int, int> assets, rooms, due, overdue, to send, missing, in repair */
    private function figures(array $dashboard): array
    {
        return [$dashboard['assetCount'], $dashboard['roomCount'], $dashboard['dueRooms']->count(), $dashboard['overdueCount'],
            $dashboard['send']->count(), $dashboard['missing']->count(), $dashboard['repair']->count()];
    }

    public function test_a_new_property_shows_its_other_figures_at_zero_and_every_room_as_never_inspected(): void
    {
        $this->furnishedRoom('301');
        $this->furnishedRoom('302');
        $this->member($this->property, 'Property Admin');

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee(['Today', '2 more never inspected', 'Nothing is waiting for repair.', '301, 302'])->viewData('dashboard');
        $this->assertSame([2, 2, 2, 0, 0, 0, 0], $this->figures($dashboard));
        $this->get(route('hams.workspace', ['show' => 'activity']))->assertSee('No activity yet.');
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

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->viewData('dashboard');
        $this->assertSame([3, 2, 1, 1, 1, 0, 1], $this->figures($dashboard));
        $this->assertSame(['302'], $dashboard['dueRooms']->pluck('hams_room_number')->all());
        $this->get(route('hams.workspace', ['show' => 'activity']))->assertSee('Mara Cruz inspected Room 301');
        // All rooms: a word for every colour.
        $this->get(route('hams.workspace', ['show' => 'rooms']))->assertOk()
            ->assertSee('data-kind="problem">301<span class="sr-only">, Has a problem', false)->assertSee('data-kind="due">302<span class="sr-only">, Due for inspection', false);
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

        $this->get(route('hams.workspace', ['show' => 'activity']))->assertSee('Ana Cruz added a file to AUR-IT-TV-0002')->assertDontSee('hams/dashboard.activity');
        $this->get(route('hams.history.index'))->assertOk()->assertSee('File added')->assertDontSee('File_added');
    }

    public function test_a_file_added_to_an_asset_reads_as_a_sentence_and_has_a_plain_name_in_history(): void
    {
        $asset = $this->asset($this->room('301'), 'TV-1');
        $this->member($this->property, 'Property Admin', 'Mara');
        HamsAssetRecordController::record($this->property, $asset, 'file_added', ['File' => ['old' => null, 'new' => 'manual.pdf']], null, null);

        $this->get(route('hams.workspace', ['show' => 'activity']))->assertOk()->assertSee('added a file to TV-1')->assertDontSee('file_added');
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
            ->assertSee('Rooms due')->assertSee('action="'.route('hams.inspections.open', $room).'"', false)
            ->assertSee(route('hams.assets.rooms'))->assertDontSee('href="'.route('hams.assets.index').'"', false)
            ->assertDontSee('Register asset')->assertDontSee('To repair')->viewData('dashboard');

        // Not the retired one, and not the one outside a room: the same number as their asset list.
        $this->assertSame(1, $dashboard['assetCount']);
        $this->get(route('hams.assets.rooms'))->assertSee('1 asset');
    }

    public function test_the_problem_waiting_longest_comes_first(): void
    {
        $other = $this->property('CEB');
        $foreign = $this->asset($this->room('101', [], $other, $this->floor($other, 'Floor 1')), 'CEB-TV', ['company_id' => $other]);
        foreach (['TV-NEW' => 1, 'TV-OLD' => 20, 'TV-MID' => 9] as $tag => $days) {
            $room = $this->room($tag);
            $this->defect($this->asset($room, $tag), $room, $this->property, $days);
        }
        $this->defect($foreign, 1, $other, 0);
        $this->member($this->property, 'Property Admin');

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee('Oldest waiting 20 days')->viewData('dashboard');
        $this->assertSame(['TV-OLD', 'TV-MID', 'TV-NEW'], $dashboard['send']->pluck('asset_tag')->all());
    }

    public function test_staff_with_floors_assigned_see_only_the_rooms_due_there(): void
    {
        $this->furnishedRoom('301');
        $second = $this->floor($this->property, 'Floor 4');
        $this->asset($this->room('401', [], $this->property, $second), 'TV-401');
        $admin = $this->member($this->property, 'Property Admin');
        $staff = $this->member($this->property, 'Staff', 'Ana');
        $this->get(route('hams.inspections.rounds'))->assertForbidden();
        $this->put(route('hams.inspections.rounds.save'), ['floors' => [$second => [$staff->id]]])->assertForbidden();
        $foreign = $this->floor($this->property('CEB'), 'Floor 1');

        $this->flushSession();
        $this->actingAs($admin)->get(route('hams.inspections.rounds'))->assertOk()->assertSee('Ana Cruz');
        $this->put(route('hams.inspections.rounds.save'), ['floors' => [$second => [$staff->id, $admin->id], $foreign => [$staff->id]]])->assertRedirect(route('hams.inspections.index'));
        $this->assertSame([[$second, $staff->id]], DB::table('hams_floor_staff')->get()->map(fn ($row) => [(int) $row->floor_id, (int) $row->user_id])->all());

        $this->flushSession();
        $dashboard = $this->actingAs($staff)->get(route('hams.workspace'))->assertOk()->assertSee(['My rounds today', 'Inspect 401'])->viewData('dashboard');
        $this->assertSame(['401'], $dashboard['dueRooms']->pluck('hams_room_number')->all());
    }

    public function test_activity_by_others_is_new_until_the_tab_is_opened(): void
    {
        $tv = $this->asset($this->room('301'), 'TV-1');
        $admin = $this->member($this->property, 'Property Admin', 'Mara');
        $this->get(route('hams.workspace'))->assertOk();
        $this->travel(5)->minutes();
        DB::table('hams_asset_history')->insert(['company_id' => $this->property, 'asset_id' => $tv, 'actor_id' => 1, 'actor_name' => 'Ben Cruz', 'role' => 'Staff', 'action' => 'problem_reported', 'created_at' => now()]);
        HamsAssetRecordController::record($this->property, $tv, 'moved', null, null, null);
        $this->travel(5)->minutes();

        $new = fn (string $tab) => $this->actingAs($admin->fresh())->get(route('hams.workspace', ['show' => $tab]))->assertOk()->viewData('activity')->where('isNew', true)->pluck('action')->all();
        $this->assertSame([['problem_reported'], ['problem_reported'], []], [$new('action'), $new('activity'), $new('activity')]);
    }

    private function defect(int $asset, int $room, int $property, int $daysAgo): void
    {
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $property, 'room_id' => $room, 'checklist_id' => ++$this->nextChecklistId,
            'inspector_id' => 1, 'inspector_name' => 'Someone', 'inspector_role' => 'staff', 'submitted_at' => now()->subDays($daysAgo)]);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $property, 'asset_id' => $asset, 'result' => 'defective',
            'asset_tag' => 'TAG', 'model_name' => 'TV', 'room_number' => '1', 'floor_name' => '1', 'created_at' => now()]);
    }

    public function test_a_started_repair_stays_on_top_of_a_long_list_and_a_problem_needs_no_room(): void
    {
        $repair = Statuslabel::factory()->create(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0])->id;
        $room = $this->room('301');
        foreach (range(1, 15) as $day) {
            $this->defect($this->asset($room, 'OLD-'.$day), $room, $this->property, 30 - $day);
        }
        $started = $this->asset($room, 'NOW-1', ['status_id' => $repair]);
        DB::table('hams_repairs')->insert(['company_id' => $this->property, 'asset_id' => $started, 'sent_at' => now(), 'started_at' => now()]);
        $this->defect($this->asset($room, 'LOOSE-1', ['location_id' => null]), $room, $this->property, 1);

        $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $this->get(route('hams.workspace'))->assertOk()->assertSeeInOrder(['NOW-1', 'OLD-1']);
        $this->member($this->property, 'Property Admin', 'Mara');
        $this->get(route('hams.workspace'))->assertOk();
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

        $dashboard = $this->get(route('hams.workspace'))->assertOk()->assertSee('To repair')
            ->assertSee(route('hams.assets.show', $broken))->assertSee('action="'.route('hams.assets.start', $broken).'"', false)
            // They have no inspections and no history to open.
            ->assertDontSee('Rooms due')->assertDontSee('Recent activity')->assertDontSee(route('hams.history.index').'"', false)
            ->viewData('dashboard');

        $this->assertSame([['TV-1'], ['TV-2']], [$dashboard['repair']->pluck('asset_tag')->all(), $dashboard['missing']->pluck('asset_tag')->all()]);
        $this->get(route('hams.assets.rooms', ['state' => 'repair']))->assertOk()->assertSee('TV-1')->assertDontSee('TV-2');
    }
}
