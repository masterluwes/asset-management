<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tags say who owns the asset: PROPERTY-DEPARTMENT-TYPE-NUMBER, e.g. HBR-ENG-AC-0001 (TI2-182). */
class HamsAssetTagTest extends TestCase
{
    private int $property;

    private int $room;

    private int $aircon;

    private int $television;

    private int $engineering;

    private int $housekeeping;

    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use']);
        $this->aircon = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Aircon', 'category_type' => 'asset', 'hams_code' => 'AC'])->id])->id;
        $this->television = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset', 'hams_code' => 'TV'])->id])->id;

        $this->property = DB::table('companies')->insertGetId(['name' => 'Harbour Hotel', 'property_code' => 'HBR', 'created_at' => now()]);
        $floor = DB::table('locations')->insertGetId(['name' => '1', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
        $this->room = DB::table('locations')->insertGetId(['name' => '101', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '101', 'hams_room_key' => '101', 'hams_room_type' => 'guest_room']);
        $this->engineering = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        $this->housekeeping = DB::table('departments')->insertGetId(['name' => 'Housekeeping', 'hams_code' => 'HK', 'company_id' => $this->property, 'created_at' => now()]);

        $admin = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $admin->groups()->attach(Group::factory()->create(['name' => 'Property Admin', 'permissions' => '{}']));
        $admin->companies()->attach($this->property);
        $this->actingAs($admin);
    }

    private function register(int $model, int $department, array $rooms = [])
    {
        return $this->post('/asset-registry', ['model_id' => $model, ...$this->kind($model), 'department_id' => $department, 'room_ids' => $rooms ?: [$this->room]]);
    }

    /** The model's category and a purchase date, which registering needs (TI2-181). */
    private function kind(int $model): array
    {
        return ['category_id' => DB::table('models')->where('id', $model)->value('category_id'), 'purchase_date' => '2026-01-15'];
    }

    public function test_numbers_count_separately_per_department_and_type()
    {
        $this->register($this->aircon, $this->engineering)->assertSessionHas('success', 'Asset HBR-ENG-AC-0001 registered.');
        $this->register($this->aircon, $this->engineering)->assertSessionHas('success', 'Asset HBR-ENG-AC-0002 registered.');
        $this->register($this->aircon, $this->housekeeping)->assertSessionHas('success', 'Asset HBR-HK-AC-0001 registered.');
        $this->register($this->television, $this->engineering)->assertSessionHas('success', 'Asset HBR-ENG-TV-0001 registered.');
        $this->assertDatabaseHas('assets', ['asset_tag' => 'HBR-HK-AC-0001', 'hams_department_id' => $this->housekeeping]);

        $this->get('/asset-registry/register')->assertOk()
            ->assertSee('&quot;ENG-AC&quot;:2', false)->assertSee('&quot;HK-AC&quot;:1', false)->assertSee('&quot;ENG-TV&quot;:1', false);
    }

    public function test_department_and_type_code_are_required()
    {
        $this->post('/asset-registry', ['model_id' => $this->aircon, ...$this->kind($this->aircon), 'room_ids' => [$this->room]])->assertSessionHasErrors('department_id');

        $heater = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Heater', 'category_type' => 'asset'])->id])->id;
        $this->register($heater, $this->engineering)
            ->assertSessionHasErrors('model_id');
        $this->get('/asset-registry/register')->assertSee('(no tag code yet)');
        $this->assertSame(0, DB::table('assets')->count());
    }

    public function test_old_tags_stay_and_used_numbers_are_never_handed_out_again()
    {
        $old = DB::table('assets')->insertGetId(['asset_tag' => 'HBR-00007', 'company_id' => $this->property, 'model_id' => $this->aircon, 'status_id' => 1]);
        // A deleted asset keeps its number, like a retired one.
        DB::table('assets')->insert(['asset_tag' => 'HBR-ENG-AC-0003', 'company_id' => $this->property, 'model_id' => $this->aircon, 'status_id' => 1, 'deleted_at' => now()]);

        $this->register($this->aircon, $this->engineering)->assertSessionHas('success', 'Asset HBR-ENG-AC-0004 registered.');
        $this->assertDatabaseHas('assets', ['id' => $old, 'asset_tag' => 'HBR-00007']);
    }

    public function test_the_tag_does_not_change_when_the_asset_is_edited()
    {
        $this->register($this->aircon, $this->engineering)->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        preg_match('/name="version" value="([^"]*)"/', $this->get("/asset-registry/$asset/edit")->getContent(), $version);

        $this->patch("/asset-registry/$asset", ['model_id' => $this->television, ...$this->kind($this->television), 'department_id' => $this->housekeeping,
            'status_id' => DB::table('assets')->value('status_id'), 'version' => html_entity_decode($version[1])])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $asset, 'asset_tag' => 'HBR-ENG-AC-0001', 'hams_department_id' => $this->housekeeping]);
    }

    public function test_several_rooms_get_consecutive_tags()
    {
        $floor = (int) DB::table('locations')->where('id', $this->room)->value('parent_id');
        $second = DB::table('locations')->insertGetId(['name' => '102', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '102', 'hams_room_key' => '102', 'hams_room_type' => 'guest_room']);

        $rooms = ['model_id' => $this->television, ...$this->kind($this->television), 'department_id' => $this->housekeeping, 'room_ids' => [$this->room, $second]];
        $this->post('/asset-registry', $rooms)->assertSessionHas('preview');
        $this->get('/asset-registry/register')->assertSeeInOrder(['HBR-HK-TV-0001', 'HBR-HK-TV-0002']);
        $this->post('/asset-registry', $rooms + ['confirmed' => "$this->room,$second"])
            ->assertSessionHas('success', '2 assets registered, HBR-HK-TV-0001 to HBR-HK-TV-0002.');
    }

    public function test_the_asset_page_explains_new_tags_only()
    {
        // Property codes may contain a hyphen themselves.
        $this->property = DB::table('companies')->insertGetId(['name' => 'Aeon Manila', 'property_code' => 'AEON-MNL', 'created_at' => now()]);
        $floor = DB::table('locations')->insertGetId(['name' => '1', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
        $this->room = DB::table('locations')->insertGetId(['name' => '101', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '101', 'hams_room_key' => '101', 'hams_room_type' => 'guest_room']);
        $this->engineering = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        auth()->user()->companies()->sync([$this->property]);
        $this->register($this->aircon, $this->engineering)->assertSessionHasNoErrors();
        $new = (int) DB::table('assets')->where('asset_tag', 'AEON-MNL-ENG-AC-0001')->value('id');
        $this->get("/asset-registry/$new")->assertOk()
            ->assertSee('AEON-MNL is the property, ENG the department, AC the asset type and 0001 the running number. The tag never changes.');

        $old = DB::table('assets')->insertGetId(['asset_tag' => 'AEON-MNL-00007', 'company_id' => $this->property, 'model_id' => $this->aircon,
            'status_id' => DB::table('assets')->value('status_id'), 'location_id' => $this->room]);
        $this->get("/asset-registry/$old")->assertOk()->assertSee('AEON-MNL-00007')->assertDontSee('the running number');
    }

    public function test_the_register_form_shows_an_error_once_and_a_plain_hint_for_the_tag()
    {
        $this->get('/asset-registry/register')->assertSee('<strong hidden></strong><small data-tag-pick>Choose a department and a model to see the tag.</small>', false);

        $heater = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Heater', 'category_type' => 'asset'])->id])->id;
        $this->from('/asset-registry/register')->register($heater, $this->engineering)->assertSessionHasErrors('model_id');
        $page = $this->get('/asset-registry/register')->getContent();
        $this->assertSame(1, substr_count($page, 'The asset type Heater has no tag code yet.'));
    }
}
