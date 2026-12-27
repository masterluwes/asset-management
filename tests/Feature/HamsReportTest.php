<?php

namespace Tests\Feature;

use App\Helpers\HamsTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

class HamsReportTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
    }

    public function test_value_page_adds_up_this_property_and_lists_warranties_ending_soon()
    {
        $today = Carbon::parse(HamsTime::today());
        $room = $this->room('301');
        // Half of a two-year life has passed.
        $this->asset($room, 'HALF', ['purchase_cost' => 1000, 'purchase_date' => $today->copy()->subYear()->toDateString(), 'hams_useful_life_years' => 2, 'warranty_months' => 13]);
        $this->asset($room, 'NODATE', ['purchase_cost' => 500]);
        $this->asset($room, 'NOCOST', ['purchase_date' => $today->copy()->subYears(3)->toDateString(), 'warranty_months' => 12]);
        $this->asset($room, 'RETIRED', ['purchase_cost' => 9000, 'status_id' => $this->retired]);
        $other = $this->property('CEB');
        $this->asset($this->room('1', [], $other, $this->floor($other, 'Floor 1')), 'OTHER', ['purchase_cost' => 7000, 'company_id' => $other]);

        $this->member($this->property, 'Property Admin');
        $page = $this->get(route('hams.assets.value'))->assertOk()->assertDontSee('OTHER')->assertDontSee('RETIRED');

        $this->assertSame([3, 1500.0, 500.0, 1, 1], [$page->viewData('total'), (float) $page->viewData('cost'), (float) $page->viewData('value'), $page->viewData('noCost'), $page->viewData('noValue')]);
        $this->assertSame(['HALF'], $page->viewData('warranties')->pluck('asset_tag')->all());
    }

    public function test_only_the_property_admin_sees_the_value_page()
    {
        foreach (['Staff', 'Maintenance Personnel'] as $role) {
            $this->member($this->property, $role);
            $this->get(route('hams.assets.value'))->assertForbidden();
        }
    }

    public function test_room_list_and_blank_forms_show_only_this_property()
    {
        $room = $this->furnishedRoom('301');
        $this->asset($room, 'GONE', ['status_id' => $this->retired]);
        $this->room('302');
        $other = $this->property('CEB');
        $otherFloor = $this->floor($other, 'Floor 9');
        $this->furnishedRoom('901', [], $other, $otherFloor);

        $this->member($this->property);
        $list = $this->get(route('hams.inspections.sheets', ['floor' => $otherFloor]))->assertOk();
        $this->assertSame(['301', '302'], $list->viewData('rooms')->pluck('hams_room_number')->all());

        // Rooms without assets have nothing to inspect.
        $forms = $this->get(route('hams.inspections.sheets', ['print' => 'forms']))->assertOk()->assertSee('TAG-'.$room)->assertDontSee('GONE');
        $this->assertSame(['301'], $forms->viewData('rooms')->pluck('hams_room_number')->all());

        $this->member($this->property, 'Maintenance Personnel');
        $this->get(route('hams.inspections.sheets'))->assertForbidden();
    }

    public function test_photo_of_a_defect_is_saved_with_its_result()
    {
        Storage::fake(config('filesystems.default'));
        $room = $this->room('301');
        [$broken, $fine] = [$this->asset($room, 'A1'), $this->asset($room, 'A2')];
        $this->member($this->property);
        $this->open($room);
        $checklist = DB::table('hams_room_checklists')->value('id');

        foreach ([$broken, $fine] as $asset) {
            $this->post(route('hams.inspections.photo', [$checklist, $asset]), ['photo' => UploadedFile::fake()->image('p.jpg')])->assertOk()->assertJsonStructure(['url']);
        }
        // Opening the room again, as after a phone went to sleep, keeps the photos.
        $this->open($room);
        $checklist = DB::table('hams_room_checklists')->max('id');
        $this->post(route('hams.inspections.submit', $checklist), ['results' => [$broken => 'defective', $fine => 'working']])->assertSessionHasNoErrors();

        $photos = DB::table('hams_inspection_results')->pluck('photo', 'asset_id');
        $this->assertNotNull($photos[$broken]);
        $this->assertNull($photos[$fine]);
        $this->get(route('hams.inspections.show', DB::table('hams_inspections')->value('id')))->assertOk()->assertSee($photos[$broken]);

        // A submitted inspection does not change anymore.
        $this->post(route('hams.inspections.photo', [$checklist, $broken]), ['photo' => UploadedFile::fake()->image('p.jpg')])->assertConflict();
    }

    public function test_photo_is_refused_for_other_files_other_assets_and_other_people()
    {
        Storage::fake(config('filesystems.default'));
        $room = $this->room('301');
        $asset = $this->asset($room, 'A1');
        $elsewhere = $this->asset($this->room('302'), 'A2');
        $this->member($this->property);
        $this->open($room);
        $checklist = DB::table('hams_room_checklists')->value('id');
        $photo = fn () => ['photo' => UploadedFile::fake()->image('p.jpg')];

        $this->postJson(route('hams.inspections.photo', [$checklist, $asset]), ['photo' => UploadedFile::fake()->create('p.php', 5)])->assertJsonMissingPath('url');
        $this->post(route('hams.inspections.photo', [$checklist, $elsewhere]), $photo())->assertNotFound();

        $this->member($this->property, 'Staff', 'Ben');
        $this->post(route('hams.inspections.photo', [$checklist, $asset]), $photo())->assertNotFound();
        $this->member($this->property('CEB'));
        $this->post(route('hams.inspections.photo', [$checklist, $asset]), $photo())->assertNotFound();
        $this->assertNull(DB::table('hams_room_checklists')->value('photos'));
    }
}
