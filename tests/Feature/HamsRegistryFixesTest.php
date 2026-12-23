<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Registry and register form fixes (TI2-26, TI2-29): status colours, tag links for everyone, the preview at the top. */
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

        $page = $this->get('/asset-registry')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-tone="danger"\s*>Defective</', $page);
        $this->assertMatchesRegularExpression('/data-tone="warning"\s*>For repair</', $page);
        $this->assertMatchesRegularExpression('/data-working="true"\s*>In use</', $page);
    }

    public function test_every_tag_in_the_list_links_to_its_asset_page()
    {
        $asset = $this->asset('HBR-ENG-AC-0001', 'In use');
        $link = '<a href="'.route('hams.assets.show', $asset).'">HBR-ENG-AC-0001</a>';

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
}
