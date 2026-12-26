<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The asset form's "What is it" group: a category, one of its models, and the model's Snipe-IT spec fields (TI2-181). */
class HamsAssetSpecTest extends TestCase
{
    private int $property;

    private int $room;

    private int $department;

    private int $aircons;

    private int $aircon;

    private int $television;

    private string $horsepower;

    private string $refrigerant;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use']);
        $this->aircons = Category::factory()->create(['name' => 'Air conditioner', 'category_type' => 'asset', 'hams_code' => 'AC'])->id;
        $fieldset = CustomFieldset::factory()->create(['name' => 'Air conditioner specs']);
        $horsepower = CustomField::factory()->numeric()->create(['name' => 'Horsepower']);
        $refrigerant = CustomField::factory()->create(['name' => 'Refrigerant', 'element' => 'listbox', 'field_values' => "R32\nR410A"]);
        $secret = CustomField::factory()->encrypt()->create(['name' => 'Service PIN']);
        $fieldset->fields()->attach([$horsepower->id => ['required' => 1, 'order' => 1], $refrigerant->id => ['required' => 0, 'order' => 2],
            $secret->id => ['required' => 0, 'order' => 3]]);
        [$this->horsepower, $this->refrigerant, $this->secret] = [$horsepower->db_column, $refrigerant->db_column, $secret->db_column];
        $this->aircon = AssetModel::factory()->create(['category_id' => $this->aircons, 'fieldset_id' => $fieldset->id, 'name' => 'Daikin Split'])->id;
        $this->television = AssetModel::factory()->create(['name' => 'Hotel TV', 'fieldset_id' => null,
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset', 'hams_code' => 'TV'])->id])->id;

        $this->property = DB::table('companies')->insertGetId(['name' => 'Harbour Hotel', 'property_code' => 'HBR', 'created_at' => now()]);
        $floor = DB::table('locations')->insertGetId(['name' => '1', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
        $this->room = DB::table('locations')->insertGetId(['name' => '101', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '101', 'hams_room_key' => '101', 'hams_room_type' => 'guest_room']);
        $this->department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        $admin = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $admin->groups()->attach(Group::factory()->create(['name' => 'Property Admin', 'permissions' => '{}']));
        $admin->companies()->attach($this->property);
        $this->actingAs($admin);
    }

    private function register(array $details)
    {
        return $this->post('/asset-registry', $details + ['model_id' => $this->aircon, 'category_id' => $this->aircons,
            'department_id' => $this->department, 'room_ids' => [$this->room], 'purchase_date' => '2026-03-15']);
    }

    public function test_the_model_is_picked_from_its_category()
    {
        $this->get('/asset-registry/register')->assertOk()
            ->assertSee('<option value="'.$this->aircons.'"', false)
            ->assertSee('data-category="'.$this->aircons.'"', false)
            ->assertSee('<option value="'.$this->television.'" data-category="'.DB::table('models')->where('id', $this->television)->value('category_id').'"', false);

        $this->register(['model_id' => $this->television, 'category_id' => $this->aircons])->assertSessionHasErrors('model_id');
        $this->register(['category_id' => ''])->assertSessionHasErrors('category_id');
        $this->register(['category_id' => 99999999])->assertSessionHasErrors('category_id');
        $this->assertSame(0, DB::table('assets')->count());
    }

    public function test_the_models_spec_fields_are_shown_checked_and_saved()
    {
        // Encrypted fields are for admins in Snipe-IT, so the HAMS form leaves them out.
        $this->get('/asset-registry/register')->assertOk()->assertSee(['Horsepower', 'Refrigerant', 'R410A', 'Turn on JavaScript in your browser to see the spec fields'])->assertDontSee('Service PIN')
            ->assertSee('name="'.$this->horsepower.'"', false);

        $this->register([])->assertSessionHasErrors([$this->horsepower => 'The Horsepower field is required.']);
        $this->register([$this->horsepower => 'strong'])->assertSessionHasErrors($this->horsepower);
        $this->register([$this->horsepower => '1.5', $this->refrigerant => 'R12'])->assertSessionHasErrors($this->refrigerant);
        $this->register([$this->horsepower => '1.5', $this->refrigerant => 'R32', $this->secret => '1234'])->assertSessionHasNoErrors();

        $asset = (int) DB::table('assets')->value('id');
        $this->assertDatabaseHas('assets', ['id' => $asset, $this->horsepower => '1.5', $this->refrigerant => 'R32', $this->secret => null]);
        $this->get("/asset-registry/$asset")->assertSeeInOrder(['Horsepower', '1.5', 'Refrigerant', 'R32']);

        // A model without spec fields saves none.
        $this->register(['model_id' => $this->television, 'category_id' => DB::table('models')->where('id', $this->television)->value('category_id'),
            $this->horsepower => '9'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('assets')->orderByDesc('id')->value($this->horsepower));
    }

    public function test_editing_a_spec_field_is_recorded()
    {
        $this->register([$this->horsepower => '1.5'])->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        $this->get("/asset-registry/$asset/edit")->assertOk()->assertSee('value="1.5"', false);
        preg_match('/name="version" value="([^"]*)"/', $this->get("/asset-registry/$asset/edit")->getContent(), $version);

        $this->patch("/asset-registry/$asset", ['model_id' => $this->aircon, 'category_id' => $this->aircons, 'status_id' => DB::table('assets')->value('status_id'),
            'department_id' => $this->department, 'purchase_date' => '2026-03-15', $this->horsepower => '2', 'version' => html_entity_decode($version[1])])
            ->assertSessionHasNoErrors();
        $this->assertEquals(['Horsepower' => ['old' => '1.5', 'new' => '2']],
            json_decode(DB::table('hams_asset_history')->where('action', 'updated')->value('changes'), true));

        // Two problems at once: each shows once, beside its own field, none hidden by the other.
        $this->patch("/asset-registry/$asset", ['model_id' => $this->aircon, 'category_id' => $this->aircons, 'status_id' => DB::table('assets')->value('status_id'),
            'department_id' => $this->department, $this->horsepower => 'strong', 'name' => str_repeat('x', 256), 'version' => 'any'])
            ->assertSessionHasErrors([$this->horsepower, 'name']);
        $errors = session('errors');
        $page = $this->get("/asset-registry/$asset/edit")->getContent();
        foreach ([$this->horsepower, 'name'] as $field) {
            $this->assertSame(1, substr_count($page, e($errors->first($field))), $field);
        }
    }

    public function test_the_department_row_can_be_shown_on_any_asset_page()
    {
        $this->assertSame('<div><dt>Department</dt><dd>Engineering</dd></div>',
            trim(view('hams.assets.department-row', ['department' => 'Engineering'])->render()));
        $this->assertStringContainsString('<dd>—</dd>', view('hams.assets.department-row', ['department' => null])->render());
    }

    public function test_starter_types_get_spec_fields_from_the_seeder()
    {
        $this->seed(\Database\Seeders\HamsModelSeeder::class);
        $this->seed(\Database\Seeders\HamsSpecFieldSeeder::class);
        $this->seed(\Database\Seeders\HamsSpecFieldSeeder::class);

        $tv = DB::table('models')->where('name', 'Samsung 43in Hotel TV')->first();
        $this->assertSame(['Screen size (inches)', 'IP address'], CustomFieldset::find($tv->fieldset_id)->fields->pluck('name')->all());
        $this->assertSame(1, CustomField::where('name', 'Capacity (litres)')->count());
        $this->assertSame(1, CustomFieldset::where('name', 'Television specs')->count());
        // A model that already had a fieldset keeps it.
        $this->assertSame('Air conditioner specs', CustomFieldset::find(DB::table('models')->where('id', $this->aircon)->value('fieldset_id'))->name);
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('assets', CustomField::where('name', 'IP address')->value('db_column')));
    }
}
