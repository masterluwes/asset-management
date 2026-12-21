<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The asset form carries Snipe-IT's purchase details: date, cost, supplier and warranty (TI2-181). */
class HamsAssetPurchaseTest extends TestCase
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
        $this->property = $this->property('HBR');
        $this->room = $this->room($this->property);
        $this->department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $this->property, 'created_at' => now()]);
        $this->member($this->property);
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    private function room(int $property): int
    {
        $floor = DB::table('locations')->insertGetId(['name' => '1', 'company_id' => $property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);

        return DB::table('locations')->insertGetId(['name' => '101', 'company_id' => $property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '101', 'hams_room_key' => '101', 'hams_room_type' => 'guest_room']);
    }

    private function member(int $property): void
    {
        $admin = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $admin->groups()->attach(Group::firstOrCreate(['name' => 'Property Admin'], ['permissions' => '{}']));
        $admin->companies()->attach($property);
        $this->flushSession();
        $this->actingAs($admin);
    }

    private function register(array $purchase)
    {
        return $this->post('/asset-registry', ['model_id' => $this->model, 'department_id' => $this->department, 'room_ids' => [$this->room]] + $purchase);
    }

    public function test_purchase_details_are_saved_shown_and_edited()
    {
        $this->get('/asset-registry/register')->assertOk()->assertSee(['Purchase date', 'Cost', 'Supplier', 'Warranty (months)']);
        $this->register(['purchase_date' => '2026-03-15', 'purchase_cost' => ' 1250.5 ', 'supplier' => ' Carrier PH ', 'warranty_months' => '24'])
            ->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        $supplier = (int) DB::table('suppliers')->where('name', 'Carrier PH')->where('hams_company_id', $this->property)->value('id');
        $this->assertNotSame(0, $supplier);
        $this->assertDatabaseHas('assets', ['id' => $asset, 'purchase_date' => '2026-03-15', 'purchase_cost' => 1250.50,
            'supplier_id' => $supplier, 'warranty_months' => 24]);
        $this->get("/asset-registry/$asset")->assertSee(['2026-03-15', '1,250.50', 'Carrier PH', '24 months']);

        // The same name in another case reuses the property's supplier, and editing changes the details.
        $this->get("/asset-registry/$asset/edit")->assertSee('value="Carrier PH"', false)->assertSee('<option value="Carrier PH">', false);
        preg_match('/name="version" value="([^"]*)"/', $this->get("/asset-registry/$asset")->getContent(), $version);
        $this->patch("/asset-registry/$asset", ['model_id' => $this->model, 'status_id' => DB::table('assets')->value('status_id'),
            'department_id' => $this->department, 'purchase_cost' => '0', 'supplier' => 'carrier ph', 'warranty_months' => '',
            'purchase_date' => '2026-03-15', 'version' => html_entity_decode($version[1])])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $asset, 'purchase_cost' => 0, 'supplier_id' => $supplier, 'warranty_months' => null]);
        $this->assertSame(1, DB::table('suppliers')->count());
        $history = json_decode(DB::table('hams_asset_history')->where('action', 'updated')->value('changes'), true);
        $this->assertEquals(['Cost' => ['old' => '1250.50', 'new' => '0.00'], 'Warranty (months)' => ['old' => '24', 'new' => null]], $history);
    }

    public function test_purchase_details_are_optional_and_checked()
    {
        $this->register(['purchase_date' => '', 'purchase_cost' => '', 'supplier' => '', 'warranty_months' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['purchase_date' => null, 'purchase_cost' => null, 'supplier_id' => null, 'warranty_months' => null]);

        foreach ([
            ['purchase_date' => now()->addDay()->toDateString()], ['purchase_date' => '15/03/2026'],
            ['purchase_cost' => '-1'], ['purchase_cost' => 'ten'],
            ['warranty_months' => '241'], ['warranty_months' => '1.5'],
            ['supplier' => str_repeat('x', 256)],
        ] as $bad) {
            $this->register($bad)->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertSame(1, DB::table('assets')->count());
        $this->assertSame(0, DB::table('suppliers')->count());
    }

    public function test_suppliers_belong_to_one_property()
    {
        $this->register(['supplier' => 'Carrier PH'])->assertSessionHasNoErrors();

        $other = $this->property('MNL');
        $this->room = $this->room($other);
        $this->department = DB::table('departments')->insertGetId(['name' => 'Engineering', 'hams_code' => 'ENG', 'company_id' => $other, 'created_at' => now()]);
        $this->member($other);
        $this->get('/asset-registry/register')->assertOk()->assertDontSee('Carrier PH');

        // The same name at another property is that property's own supplier.
        $this->register(['supplier' => 'Carrier PH'])->assertSessionHasNoErrors();
        $this->assertSame([$this->property, $other], DB::table('suppliers')->orderBy('id')->pluck('hams_company_id')->map(fn ($id) => (int) $id)->all());
    }
}
