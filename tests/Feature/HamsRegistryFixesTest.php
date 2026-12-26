<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Registry and register form fixes (TI2-26, TI2-29, then the asset pages pass): status colours, tag links, name-first pages and more. */
class HamsRegistryFixesTest extends TestCase
{
    private int $property;

    private int $room;

    private int $model;

    private int $department;

    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use']);
        $this->model = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Aircon', 'category_type' => 'asset', 'hams_code' => 'AC'])->id])->id;
        $this->property = DB::table('companies')->insertGetId(['name' => 'Hotel HBR', 'property_code' => 'HBR', 'created_at' => now()]);
        $floor = DB::table('locations')->insertGetId(['name' => '1', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
        foreach (['101', '102'] as $number) {
            $this->room = DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $this->property, 'parent_id' => $floor,
                'hams_type' => 'room', 'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => 'guest_room']);
        }
        $this->department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        $this->member('Property Admin');
    }

    private function member(string $role): void
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $role], ['permissions' => '{}']));
        $user->companies()->attach($this->property);
        $this->flushSession();
        $this->actingAs($user);
    }

    private function asset(string $tag, string $status): int
    {
        return DB::table('assets')->insertGetId(['asset_tag' => $tag, 'model_id' => $this->model, 'company_id' => $this->property,
            'location_id' => $this->room, 'status_id' => Statuslabel::firstOrCreate(['name' => $status], ['deployable' => 0, 'pending' => 1, 'archived' => 0])->id]);
    }

    public function test_defective_is_red_and_for_repair_amber_with_their_words_kept()
    {
        $this->asset('HBR-ENG-AC-0001', 'Defective');
        $this->asset('HBR-ENG-AC-0002', 'For repair');
        $this->asset('HBR-ENG-AC-0003', 'In use');
        // Neither deployable, pending nor archived: in repair, whatever its name.
        Statuslabel::factory()->create(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0]);
        $repair = $this->asset('HBR-ENG-AC-0004', 'For maintenance');

        $page = $this->get('/asset-registry')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-tone="danger"\s*>Defective</', $page);
        $this->assertMatchesRegularExpression('/data-tone="warning"\s*>For repair</', $page);
        $this->assertMatchesRegularExpression('/data-working="true"\s*>In use</', $page);
        $this->assertMatchesRegularExpression('/data-tone="warning"\s*>For maintenance</', $page);
        $this->assertMatchesRegularExpression('/data-tone="warning"\s*>For maintenance</', $this->get("/asset-registry/$repair")->assertOk()->getContent());
    }

    public function test_every_tag_in_the_list_links_to_its_asset_page()
    {
        $asset = $this->asset('HBR-ENG-AC-0001', 'In use');
        $link = '<a href="'.route('hams.assets.show', $asset).'" data-row-link>HBR-ENG-AC-0001</a>';

        $this->member('Staff');
        $this->get('/room-assets')->assertOk()->assertSee($link, false);
        $this->get("/asset-registry/$asset")->assertOk();
    }

    public function test_the_preview_of_several_rooms_comes_first_with_its_confirm_button()
    {
        $rooms = DB::table('locations')->where('hams_type', 'room')->pluck('id')->all();
        $this->from('/asset-registry/register')->post('/asset-registry', ['model_id' => $this->model, 'department_id' => $this->department,
            'room_ids' => $rooms, 'purchase_date' => '2026-03-15', 'category_id' => DB::table('models')->where('id', $this->model)->value('category_id')])
            ->assertSessionHas('preview');
        $this->assertSame(0, DB::table('assets')->count());

        $this->get('/asset-registry/register')
            ->assertSeeInOrder(['Not saved yet, check these assets', 'Register 2 assets', 'HBR-ENG-AC-0001', 'HBR-ENG-AC-0002', 'Category']);
    }

    public function test_the_asset_page_leads_with_the_name_and_puts_edit_and_move_at_the_top()
    {
        DB::table('models')->where('id', $this->model)->update(['name' => 'Samsung 43in Hotel TV']);
        $asset = $this->asset('HBR-ENG-AC-0001', 'In use');

        $this->get("/asset-registry/$asset")->assertOk()
            ->assertSee('<h1>Samsung 43in Hotel TV</h1>', false)
            ->assertSeeInOrder(['<h1>Samsung 43in Hotel TV</h1>', 'Room 102', 'Floor 1', 'HBR-ENG-AC-0001', 'In use', trans('hams/assets.move_short'), trans('hams/assets.edit'), trans('hams/assets.details')], false)
            ->assertSee(route('hams.assets.move.form', $asset), false);

        // Staff without "Manage assets" see the page, but neither button.
        $this->member('Staff');
        $this->get("/asset-registry/$asset")->assertOk()->assertSee('<h1>Samsung 43in Hotel TV</h1>', false)
            ->assertDontSee(route('hams.assets.move.form', $asset))->assertDontSee(route('hams.assets.edit', $asset));
    }

    public function test_the_history_condition_and_files_tabs_also_lead_with_the_asset_name()
    {
        DB::table('models')->where('id', $this->model)->update(['name' => 'Samsung 43in Hotel TV']);
        $asset = $this->asset('HBR-ENG-AC-0001', 'In use');

        foreach (['history', 'condition', 'files'] as $tab) {
            $this->get(route('hams.assets.'.$tab, $asset))->assertOk()
                ->assertSee('<title>Samsung 43in Hotel TV', false)
                ->assertSeeInOrder(['<h1>Samsung 43in Hotel TV</h1>', 'Room 102', 'Floor 1', 'HBR-ENG-AC-0001', 'In use'], false);
        }
    }

    public function test_register_rooms_open_one_floor_and_keep_and_count_rooms_ticked_elsewhere()
    {
        $upper = DB::table('locations')->insertGetId(['name' => '2', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 2]);
        $suite = DB::table('locations')->insertGetId(['name' => '201', 'company_id' => $this->property, 'parent_id' => $upper,
            'hams_type' => 'room', 'hams_room_number' => '201', 'hams_room_key' => '201', 'hams_room_type' => 'guest_room']);

        $fresh = $this->get('/asset-registry/register')->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/data-room-floor\s+open/', $fresh), 'Only the first floor starts open.');
        $this->assertMatchesRegularExpression('/data-room-floor\s+open\s*>\s*<summary><span>Floor 1<\/span>/', $fresh);
        $this->assertStringContainsString('No rooms ticked yet', $fresh);

        // Back after an error with rooms ticked on both floors: floor 1 is open, floor 2 stays closed with its tick kept and counted.
        $page = $this->withSession(['_old_input' => ['room_ids' => [(string) $this->room, (string) $suite]]])->get('/asset-registry/register')->getContent();
        $this->assertMatchesRegularExpression('/data-room-floor\s+open\s*>\s*<summary><span>Floor 1<\/span>/', $page);
        $this->assertMatchesRegularExpression('/data-room-floor\s*>\s*<summary><span>Floor 2<\/span>/', $page);
        $this->assertMatchesRegularExpression('/value="'.$this->room.'" checked/', $page);
        $this->assertMatchesRegularExpression('/value="'.$suite.'" checked/', $page);
        $this->assertStringContainsString('2 rooms ticked', $page);
        $this->assertSame(2, substr_count($page, '>1 ticked</small>'));
    }

    public function test_open_defects_on_the_dashboard_opens_the_assets_whose_latest_result_is_defective_or_missing()
    {
        $tv = $this->asset('HBR-ENG-AC-0001', 'In use');
        $safe = $this->asset('HBR-ENG-AC-0002', 'In use');
        $lamp = $this->asset('HBR-ENG-AC-0003', 'In use');
        $this->asset('HBR-ENG-AC-0004', 'In use');
        $this->inspected($tv, 'defective');
        $this->inspected($safe, 'missing');
        $this->inspected($lamp, 'defective');
        $this->inspected($lamp, 'working');

        $link = route('hams.assets.index', ['condition' => 'open_defects']);
        $this->get(route('hams.workspace'))->assertOk()->assertSee('href="'.$link.'"', false)
            ->assertSeeInOrder([trans('hams/dashboard.open_defects'), '<strong>2</strong>'], false);
        $this->get($link)->assertOk()
            ->assertSee(trans_choice('hams/assets.count', 2, ['count' => 2]))
            ->assertSee('HBR-ENG-AC-0001')->assertSee('HBR-ENG-AC-0002')
            ->assertDontSee('HBR-ENG-AC-0003')->assertDontSee('HBR-ENG-AC-0004')
            ->assertSee('<option value="open_defects" selected', false);
    }

    private int $checklist = 0;

    private function inspected(int $asset, string $result): void
    {
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $this->property, 'room_id' => $this->room,
            'checklist_id' => ++$this->checklist, 'inspector_id' => 1, 'inspector_name' => 'Ben Cruz', 'inspector_role' => 'staff', 'submitted_at' => now()]);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $this->property, 'asset_id' => $asset,
            'result' => $result, 'asset_tag' => 'X', 'room_number' => '102', 'floor_name' => '1', 'created_at' => now()]);
    }
}
