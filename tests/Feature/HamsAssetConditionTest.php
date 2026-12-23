<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

/**
 * TI2-35 (FR-29): one asset's Condition tab, its timeline and its repair-or-replace summary.
 */
class HamsAssetConditionTest extends TestCase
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

    /** One submitted inspection of $asset, with the room it was in at that time. */
    private function inspectionResult(int $asset, string $result, string $when, string $room, ?string $note = null, string $inspector = 'Ben Cruz'): int
    {
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $this->property, 'room_id' => $this->room('X'.$this->nextChecklistId),
            'checklist_id' => ++$this->nextChecklistId, 'inspector_id' => 1, 'inspector_name' => $inspector, 'inspector_role' => 'staff', 'submitted_at' => $when]);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $this->property, 'asset_id' => $asset,
            'result' => $result, 'note' => $note, 'asset_tag' => 'TV-1', 'room_number' => $room, 'floor_name' => 'Floor 3', 'created_at' => $when]);

        return $inspection;
    }

    private function event(int $asset, string $action, string $when, ?string $summary = null, ?string $reason = null): void
    {
        DB::table('hams_asset_history')->insert(['company_id' => $this->property, 'asset_id' => $asset, 'actor_id' => 1, 'actor_name' => 'admin',
            'role' => 'Property Admin', 'action' => $action, 'summary' => $summary, 'reason' => $reason, 'created_at' => $when]);
    }

    public function test_the_timeline_follows_the_asset_across_rooms_with_lifecycle_events_newest_first(): void
    {
        $tv = $this->asset($this->room('302'), 'TV-1');
        $this->event($tv, 'registered', '2026-01-05 09:00:00', 'TV-1');
        $first = $this->inspectionResult($tv, 'working', '2026-03-01 10:00:00', '301');
        $this->event($tv, 'updated', '2026-03-15 10:00:00');
        $this->event($tv, 'moved', '2026-04-01 10:00:00', 'Moved from Floor 3 · 301 to Floor 3 · 302');
        $last = $this->inspectionResult($tv, 'defective', '2026-05-01 10:00:00', '302', 'Screen cracked', 'Ana Cruz');
        $this->member($this->property, 'Property Admin');

        $response = $this->get(route('hams.assets.condition', $tv))->assertOk();

        $this->assertSame(['inspection', 'event', 'inspection', 'event'], $response->viewData('timeline')->pluck('kind')->all());
        $response->assertSeeInOrder(['Defective', 'Needs defect report', 'Inspected in Floor 3 · 302', 'Ana Cruz', 'May 1, 2026', 'Screen cracked',
            'Moved from Floor 3 · 301 to Floor 3 · 302', 'Working', 'Inspected in Floor 3 · 301', 'Ben Cruz', 'Registered'], false);
        $response->assertSee(route('hams.inspections.show', $last))->assertSee(route('hams.inspections.show', $first))->assertDontSee('Edited');
    }

    public function test_the_summary_shows_age_inspections_failures_of_the_last_12_months_and_the_latest_condition(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(12, 0));
        $tv = $this->asset($this->room('301'), 'TV-1', ['created_at' => '2025-06-16 08:00:00']);
        $this->inspectionResult($tv, 'missing', '2025-10-01 10:00:00', '301');
        $this->inspectionResult($tv, 'defective', '2026-02-01 10:00:00', '301');
        $this->inspectionResult($tv, 'missing', '2026-06-01 10:00:00', '301');
        $this->inspectionResult($tv, 'working', '2026-12-01 10:00:00', '301');
        $this->member($this->property, 'Property Admin');

        $summary = $this->get(route('hams.assets.condition', $tv))->assertOk()
            ->assertSee('1 year 6 months (registered Jun 16, 2025)')->assertSee('1 defective · 1 missing')
            ->viewData('summary');

        $this->assertSame([4, 1, 1, 'working', '2026-12-01 10:00:00'],
            [$summary->inspections, $summary->defective, $summary->missing, $summary->latest->result, (string) $summary->latest->submitted_at]);
    }

    public function test_a_retired_asset_keeps_its_condition_tab_and_long_timelines_are_paged(): void
    {
        $tv = $this->asset($this->room('301'), 'TV-1', ['status_id' => $this->retired]);
        foreach (range(1, 21) as $day) {
            $this->inspectionResult($tv, 'working', sprintf('2026-10-%02d 08:00:00', $day), '301');
        }
        $this->event($tv, 'retired', '2026-11-01 08:00:00', null, 'Broken');
        $this->member($this->property, 'Property Admin');

        $page = $this->get(route('hams.assets.condition', $tv))->assertOk()->assertSee('Retired')->assertSee('Broken')->viewData('timeline');
        $this->assertSame([22, 20], [$page->total(), $page->count()]);
        $this->assertCount(2, $this->get(route('hams.assets.condition', [$tv, 'page' => 2]))->assertOk()->viewData('timeline'));
        $this->get(route('hams.assets.show', $tv))->assertOk()->assertSee(route('hams.assets.condition', $tv));
    }

    public function test_only_the_property_admin_of_the_assets_own_property_can_open_it_read_only(): void
    {
        $tv = $this->asset($this->room('301'), 'TV-1');
        $other = $this->property('CEB');
        $theirs = $this->asset($this->room('101', [], $other, $this->floor($other, 'Floor 1')), 'TV-9', ['company_id' => $other]);

        $staff = $this->member($this->property, 'Staff');
        $staff->permissions = json_encode(['assets.edit' => '1']);
        $staff->save();
        $this->get(route('hams.assets.condition', $tv))->assertForbidden();
        $this->get(route('hams.assets.show', $tv))->assertOk()->assertDontSee(route('hams.assets.condition', $tv));
        $this->member($this->property, 'Maintenance Personnel');
        $this->get(route('hams.assets.condition', $tv))->assertForbidden();

        $this->member($this->property, 'Property Admin');
        $this->get(route('hams.assets.condition', $theirs))->assertNotFound();
        foreach (['post', 'patch', 'delete'] as $method) {
            $this->{$method}(route('hams.assets.condition', $tv))->assertStatus(405);
        }
    }
}
