<?php

namespace Tests\Feature;

use App\Http\Controllers\HamsAssetRecordController;
use App\Models\Statuslabel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

/**
 * The property calendar: inspections due and done, repairs, warranties and asset records by Manila day.
 */
class HamsCalendarTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
        Carbon::setTestNow($this->manila('2027-03-10 09:00'));
    }

    /** A Manila time as the application saves it. */
    private function manila(string $time): string
    {
        return Carbon::parse($time, 'Asia/Manila')->setTimezone(config('app.timezone'))->toDateTimeString();
    }

    private function calendar(array $query = []): TestResponse
    {
        return $this->get(route('hams.calendar', $query))->assertOk();
    }

    /** @return array<string, int> the total of each kind on a day */
    private function totals(TestResponse $page, string $date): array
    {
        return collect($page->viewData('days')[$date] ?? [])->map->sum('total')->all();
    }

    public function test_page_renders_and_starts_on_today(): void
    {
        $this->member($this->property);

        $this->calendar()->assertSee('March 2027')->assertSee('Wednesday, March 10')->assertSee('Nothing on this day.');
    }

    public function test_requires_a_property_role(): void
    {
        $this->get(route('hams.calendar'))->assertRedirect(route('login'));
        $admin = $this->member($this->property, 'Super Admin');
        $admin->companies()->detach();
        $this->get(route('hams.calendar'))->assertForbidden();
    }

    public function test_a_room_is_on_the_day_its_next_inspection_is_due_and_late_rooms_are_today(): void
    {
        [$soon, $late] = [$this->furnishedRoom('301'), $this->furnishedRoom('302')];
        $this->furnishedRoom('303');
        $this->room('305');
        $this->furnishedRoom('304', ['hams_out_of_service' => true]);
        DB::table('companies')->where('id', $this->property)->update(['hams_inspection_interval_days' => 30]);
        // Early on 21 February in Manila it is still the 20th in the zone records are saved in.
        $this->inspected($soon, $this->manila('2027-02-21 07:30'));
        $this->inspected($late, $this->manila('2027-01-05 10:00'));
        $this->member($this->property);

        $page = $this->calendar();
        $this->assertSame(['due' => 2], $this->totals($page, '2027-03-10'), 'the late room and the one never inspected, not the one without assets');
        $this->assertSame(['due' => 1], $this->totals($page, '2027-03-23'));
        $page->assertSee('action="'.route('hams.inspections.open', $late).'"', false);
        $this->assertSame(['done' => 1], $this->totals($this->calendar(['month' => '2027-02']), '2027-02-21'));
        $this->calendar(['day' => '2027-02-21'])->assertSee('Room 301')->assertSee('Inspected by Someone at 7:30 AM');
    }

    public function test_repairs_warranties_and_records_are_on_their_days(): void
    {
        $repair = Statuslabel::factory()->create(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0]);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1', ['purchase_date' => '2026-03-15', 'warranty_months' => 12]);
        $this->asset($room, 'TV-2', ['purchase_date' => '2026-03-15', 'warranty_months' => 12, 'status_id' => $this->retired]);
        $this->member($this->property, 'Property Admin', 'Mara');
        HamsAssetRecordController::record($this->property, $tv, 'updated', ['Status' => ['old' => 'In use', 'new' => $repair->name]], null, null);
        HamsAssetRecordController::record($this->property, $tv, 'updated', ['Status' => ['old' => $repair->name, 'new' => 'In use']], null, null);

        $page = $this->calendar();
        $this->assertSame(['due' => 1, 'repair' => 1, 'records' => 2], $this->totals($page, '2027-03-10'));
        $this->assertSame(['warranty' => 1], $this->totals($page, '2027-03-15'), 'the retired TV is left out');
        $page->assertSee(route('hams.assets.show', $tv))->assertSee('2 edits');
        $this->calendar(['day' => '2027-03-15'])->assertSee('TV-1')->assertDontSee('TV-2');

        // One kind at a time.
        $this->assertSame(['repair' => 1], $this->totals($this->calendar(['show' => 'repair']), '2027-03-10'));
    }

    public function test_maintenance_see_repairs_and_warranties_but_no_inspections_or_records(): void
    {
        $tv = $this->asset($this->room('301'), 'TV-1', ['purchase_date' => '2026-03-15', 'warranty_months' => 12]);
        $this->member($this->property, 'Property Admin');
        HamsAssetRecordController::record($this->property, $tv, 'file_added', null, null, null);
        $this->member($this->property, 'Maintenance Personnel');

        // Asking for a kind the role does not have shows what it does have.
        $page = $this->calendar(['show' => 'records'])->assertDontSee('Inspections due')->assertDontSee('Asset records');
        $this->assertSame([], $this->totals($page, '2027-03-10'));
        $this->assertSame(['warranty' => 1], $this->totals($page, '2027-03-15'));
    }

    public function test_another_property_is_never_on_the_calendar(): void
    {
        $other = $this->property('CEB');
        $room = $this->room('901', [], $other, $this->floor($other, 'Floor 9'));
        $asset = $this->asset($room, 'CEB-1', ['company_id' => $other, 'purchase_date' => '2026-03-15', 'warranty_months' => 12]);
        DB::table('hams_inspections')->insert(['company_id' => $other, 'room_id' => $room, 'checklist_id' => 5, 'inspector_id' => 1,
            'inspector_name' => 'Someone', 'inspector_role' => 'staff', 'submitted_at' => $this->manila('2027-03-09 10:00')]);
        $this->member($this->property, 'Property Admin');
        HamsAssetRecordController::record($other, $asset, 'registered', null, null, null);

        $this->assertTrue($this->calendar()->viewData('days')->isEmpty());
    }

    public function test_the_month_and_year_lists_open_the_chosen_month_and_keep_the_filter(): void
    {
        $this->member($this->property);

        $page = $this->calendar(['month' => '11', 'year' => '2029', 'show' => 'warranty'])->assertSee('November 2029')
            ->assertSee('<option value="11" selected>November</option>', false)->assertSee('<option selected>2029</option>', false)
            ->assertSee('<input type="hidden" name="show" value="warranty">', false);
        $this->assertSame(12, preg_match_all('/<option value="\d\d"/', $page->getContent()));
        $this->assertSame(range(2022, 2032), $page->viewData('years'));
        // A year outside the usual list, reached with the arrows, is still in it.
        $this->assertContains(2040, $this->calendar(['month' => '2040-01'])->viewData('years'));
        $this->calendar(['month' => '13', 'year' => '2029'])->assertSee('March 2027');
        $this->calendar(['month' => ['x'], 'year' => ['x']])->assertSee('March 2027');
    }

    public function test_an_address_that_is_not_a_date_opens_this_month(): void
    {
        $this->member($this->property);

        foreach (['month' => '2027-13', 'day' => '2027-02-31'] as $key => $value) {
            $this->calendar([$key => $value])->assertSee('March 2027');
        }
        $this->calendar(['day' => ['x']])->assertSee('March 2027');
    }
}
