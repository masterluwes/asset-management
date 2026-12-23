<?php

namespace Tests\Feature;

use App\Http\Controllers\HamsAssetRecordController;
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

    public function test_a_new_property_shows_every_figure_at_zero_and_every_room_as_not_inspected(): void
    {
        $this->room('301');
        $this->room('302');
        $this->member($this->property, 'Property Admin');

        $dashboard = $this->get(route('hams.workspace'))->assertOk()
            ->assertSee('property-dashboard', false)->assertSee('Not inspected yet')->assertSee('No activity yet.')
            ->viewData('dashboard');

        $this->assertSame([0, 2, 2, 0, 0, 0], [$dashboard['assetCount'], $dashboard['roomCount'], $dashboard['dueCount'],
            $dashboard['overdueCount'], $dashboard['defectCount'], $dashboard['inRepairCount']]);
    }

    public function test_figures_fill_in_from_inspections_and_asset_statuses(): void
    {
        $fresh = $this->room('301');
        $late = $this->room('302');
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

        $this->assertSame([2, 1, 1, 1, 1], [$dashboard['assetCount'], $dashboard['dueCount'], $dashboard['overdueCount'],
            $dashboard['defectCount'], $dashboard['inRepairCount']]);
        $this->assertSame(['302'], $dashboard['dueRooms']->pluck('hams_room_number')->all());
    }

    public function test_a_file_added_to_an_asset_reads_as_a_sentence_and_has_a_plain_name_in_history(): void
    {
        $asset = $this->asset($this->room('301'), 'TV-1');
        $this->member($this->property, 'Property Admin', 'Mara');
        HamsAssetRecordController::record($this->property, $asset, 'file_added', ['File' => ['old' => null, 'new' => 'manual.pdf']], null, null);

        $this->get(route('hams.workspace'))->assertOk()->assertSee('added a file to TV-1')->assertDontSee('file_added');
        $this->get(route('hams.history.index'))->assertOk()->assertSee('File added')->assertDontSee('File_added');
    }

    public function test_staff_keep_their_assigned_assets_home(): void
    {
        $this->member($this->property, 'Staff');

        $this->get(route('hams.workspace'))->assertOk()->assertDontSee('property-dashboard', false)->assertViewMissing('dashboard');
    }
}
