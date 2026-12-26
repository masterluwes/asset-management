<?php

namespace Tests\Feature;

use App\Helpers\HamsTime;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The asset form's Purchase group: Snipe-IT's purchase details, the date installed and a photo (TI2-181). */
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

    private function register(array $purchase, array $rooms = [])
    {
        return $this->post('/asset-registry', $purchase + ['model_id' => $this->model, 'department_id' => $this->department,
            'room_ids' => $rooms ?: [$this->room], 'purchase_date' => '2026-03-15',
            'category_id' => DB::table('models')->where('id', $this->model)->value('category_id')]);
    }

    private function version(int $asset): string
    {
        preg_match('/name="version" value="([^"]*)"/', $this->get("/asset-registry/$asset/edit")->getContent(), $version);

        return html_entity_decode($version[1]);
    }

    private function photoPath(int $asset): string
    {
        return 'assets/'.DB::table('assets')->where('id', $asset)->value('image');
    }

    public function test_purchase_details_are_saved_shown_and_edited()
    {
        $this->get('/asset-registry/register')->assertOk()
            ->assertSeeInOrder(['What is it', 'Category', 'Model', 'Where and who', 'Department', 'Purchase', 'Purchase date', 'Date installed', 'Order number', 'Photo']);
        $this->register(['purchase_cost' => ' 1250.5 ', 'useful_life_years' => '5', 'supplier' => ' Carrier PH ', 'warranty_months' => '24',
            'order_number' => ' PO-7781 ', 'installed_on' => '2026-03-20'])->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        $supplier = (int) DB::table('suppliers')->where('name', 'Carrier PH')->where('hams_company_id', $this->property)->value('id');
        $this->assertNotSame(0, $supplier);
        $this->assertDatabaseHas('assets', ['id' => $asset, 'purchase_date' => '2026-03-15', 'purchase_cost' => 1250.50,
            'supplier_id' => $supplier, 'warranty_months' => 24, 'order_number' => 'PO-7781', 'hams_installed_on' => '2026-03-20']);
        $this->get("/asset-registry/$asset")->assertSee(['Mar 15, 2026', '1,250.50', 'Carrier PH', '24 months', 'PO-7781', 'Mar 20, 2026', 'Engineering']);

        // The same name in another case reuses the property's supplier, and editing changes the details.
        $this->get("/asset-registry/$asset/edit")->assertSee('value="Carrier PH"', false)->assertSee('<option value="Carrier PH">', false);
        $this->patch("/asset-registry/$asset", ['model_id' => $this->model, 'category_id' => DB::table('models')->where('id', $this->model)->value('category_id'),
            'status_id' => DB::table('assets')->value('status_id'), 'department_id' => $this->department, 'purchase_cost' => '0',
            'useful_life_years' => '5', 'supplier' => 'carrier ph', 'warranty_months' => '', 'purchase_date' => '2026-03-15', 'order_number' => 'PO-7781',
            'installed_on' => '2026-03-21', 'version' => $this->version($asset)])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $asset, 'purchase_cost' => 0, 'supplier_id' => $supplier, 'warranty_months' => null]);
        $this->assertSame(1, DB::table('suppliers')->count());
        $history = json_decode(DB::table('hams_asset_history')->where('action', 'updated')->value('changes'), true);
        $this->assertEquals(['Cost' => ['old' => '1250.50', 'new' => '0.00'], 'Warranty (months)' => ['old' => '24', 'new' => null],
            'Date installed' => ['old' => '2026-03-20', 'new' => '2026-03-21']], $history);
    }

    public function test_the_purchase_date_is_required_and_details_are_checked()
    {
        $this->register(['purchase_date' => ''])
            ->assertSessionHasErrors(['purchase_date' => 'Enter the purchase date. It is needed to work out the asset\'s depreciation.']);
        $this->register(['purchase_cost' => '', 'supplier' => '', 'warranty_months' => '', 'order_number' => '', 'installed_on' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['purchase_cost' => null, 'supplier_id' => null, 'warranty_months' => null, 'order_number' => null, 'hams_installed_on' => null]);

        foreach ([
            ['purchase_date' => HamsTime::local(now()->addDay())->toDateString()], ['purchase_date' => '15/03/2026'],
            ['purchase_cost' => '-1'], ['purchase_cost' => 'ten'],
            ['useful_life_years' => '0'], ['useful_life_years' => '51'], ['useful_life_years' => '2.5'],
            ['warranty_months' => '241'], ['warranty_months' => '1.5'],
            ['supplier' => str_repeat('x', 256)], ['order_number' => str_repeat('x', 192)],
            ['installed_on' => HamsTime::local(now()->addDay())->toDateString()],
            ['photo' => UploadedFile::fake()->create('manual.pdf', 10, 'application/pdf')],
            ['photo' => UploadedFile::fake()->image('huge.jpg')->size(6000)],
        ] as $bad) {
            $this->register($bad)->assertSessionHasErrors(array_key_first($bad));
        }
        // Installed before it was bought (the purchase date is 2026-03-15).
        $this->register(['installed_on' => '2026-03-14'])->assertSessionHasErrors(['installed_on' => 'The date installed cannot be before the purchase date. Check both dates.']);
        $this->assertSame(1, DB::table('assets')->count());
        $this->assertSame(0, DB::table('suppliers')->count());

        // Once an asset has a purchase date, an edit cannot clear it.
        $asset = (int) DB::table('assets')->value('id');
        $this->patch("/asset-registry/$asset", ['model_id' => $this->model, 'category_id' => DB::table('models')->where('id', $this->model)->value('category_id'),
            'status_id' => DB::table('assets')->value('status_id'), 'purchase_date' => '', 'version' => $this->version($asset)])
            ->assertSessionHasErrors('purchase_date');
    }

    public function test_the_useful_life_entered_when_registering_gives_the_current_value()
    {
        $this->travelTo('2026-12-26 04:00:00');
        $this->get('/asset-registry/register')->assertSeeInOrder(['Cost (', 'Useful life (years)', 'Order number']);
        // A cost needs a useful life, or its value could never be worked out.
        $this->register(['purchase_cost' => '32000'])->assertSessionHasErrors(['useful_life_years' => 'Enter how many years it will be used, so its current value can be worked out.']);
        $this->assertSame(0, DB::table('assets')->count());

        $this->register(['purchase_cost' => '32000', 'useful_life_years' => '5'])->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        $this->assertDatabaseHas('assets', ['id' => $asset, 'hams_useful_life_years' => 5]);
        $this->get("/asset-registry/$asset")->assertSeeInOrder(['Useful life', '5 years', 'Current value', '27,200.00', '9 of 60 months used']);

        $save = fn (array $changes) => $this->patch("/asset-registry/$asset", $changes + ['model_id' => $this->model, 'department_id' => $this->department,
            'category_id' => DB::table('models')->where('id', $this->model)->value('category_id'), 'status_id' => DB::table('assets')->value('status_id'),
            'purchase_date' => '2026-03-15', 'purchase_cost' => '32000', 'version' => $this->version($asset)])->assertSessionHasNoErrors();
        $save(['useful_life_years' => '10']);
        $history = json_decode(DB::table('hams_asset_history')->where('action', 'updated')->value('changes'), true);
        $this->assertEquals(['Useful life (years)' => ['old' => '5', 'new' => '10']], $history);

        // A month counts once it is complete, and the value stops at zero.
        foreach (['2026-04-14' => ['32,000.00', '0 of 120'], '2026-04-15' => ['31,733.33', '1 of 120'], '2040-01-01' => ['0.00', '120 of 120']] as $day => $shown) {
            $this->travelTo($day.' 04:00:00');
            $this->get("/asset-registry/$asset")->assertSeeInOrder(['Current value', $shown[0], $shown[1].' months used']);
        }

        // An older asset can still be saved without it; the page then says it is missing and shows no value.
        $save(['useful_life_years' => '']);
        $this->get("/asset-registry/$asset")->assertDontSee('Current value')->assertSeeInOrder(['missing', 'Useful life']);
    }

    public function test_the_photo_is_saved_shown_and_replaced()
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->register(['photo' => UploadedFile::fake()->image('aircon.jpg', 800, 600)])->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        $first = $this->photoPath($asset);
        Storage::disk('public')->assertExists($first);
        $this->get("/asset-registry/$asset")->assertSee(Storage::disk('public')->url($first), false);

        $this->patch("/asset-registry/$asset", ['model_id' => $this->model, 'category_id' => DB::table('models')->where('id', $this->model)->value('category_id'),
            'status_id' => DB::table('assets')->value('status_id'), 'department_id' => $this->department, 'purchase_date' => '2026-03-15',
            'photo' => UploadedFile::fake()->image('new.png'), 'version' => $this->version($asset)])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($this->photoPath($asset));
        $this->assertNotSame($first, $this->photoPath($asset));
        $this->assertSame(['Photo'], array_keys(json_decode(DB::table('hams_asset_history')->where('action', 'updated')->value('changes'), true)));
    }

    public function test_a_photo_is_kept_through_the_preview_of_several_rooms_and_only_for_it()
    {
        Storage::fake('public');
        Storage::fake('local');
        $floor = (int) DB::table('locations')->where('id', $this->room)->value('parent_id');
        $second = DB::table('locations')->insertGetId(['name' => '102', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '102', 'hams_room_key' => '102', 'hams_room_type' => 'guest_room']);
        $third = DB::table('locations')->insertGetId(['name' => '103', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '103', 'hams_room_key' => '103', 'hams_room_type' => 'guest_room']);

        $this->from('/asset-registry/register')->register(['photo' => UploadedFile::fake()->image('tv.jpg')], [$this->room, $second])->assertSessionHas('preview');
        $this->get('/asset-registry/register')->assertSee('The photo you chose is kept');
        // Changing the rooms after the preview keeps the photo: the new preview still says so.
        $this->from('/asset-registry/register')->register(['keep_photo' => '1'], [$this->room, $second, $third])->assertSessionHas('preview');
        $this->get('/asset-registry/register')->assertSee('The photo you chose is kept');
        $this->register(['confirmed' => "$this->room,$second", 'keep_photo' => '1'], [$this->room, $second])->assertSessionHasNoErrors();
        $photos = DB::table('assets')->orderBy('id')->pluck('image');
        $this->assertCount(2, $photos->filter()->unique());
        $photos->each(fn ($photo) => Storage::disk('public')->assertExists("assets/$photo"));
        $this->assertSame([], Storage::disk('local')->allFiles('app/hams-photos'));

        // A preview that was left gives its photo to nothing else.
        $this->from('/asset-registry/register')->register(['photo' => UploadedFile::fake()->image('left.jpg')], [$this->room, $second])->assertSessionHas('preview');
        $this->register([])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('assets')->orderByDesc('id')->value('image'));
        $this->assertSame([], Storage::disk('local')->allFiles('app/hams-photos'));

        // Opening a fresh form drops a photo held from a registration that was left.
        $this->from('/asset-registry/register')->register(['photo' => UploadedFile::fake()->image('left.jpg')], [$this->room, $second])->assertSessionHas('preview');
        $this->get('/asset-registry/register')->assertSee('The photo you chose is kept');
        $this->get('/asset-registry/register')->assertDontSee('The photo you chose is kept');
        $this->assertSame([], Storage::disk('local')->allFiles('app/hams-photos'));
    }

    public function test_a_photo_is_kept_when_the_rooms_change_to_one_after_the_preview()
    {
        Storage::fake('public');
        Storage::fake('local');
        $floor = (int) DB::table('locations')->where('id', $this->room)->value('parent_id');
        $second = DB::table('locations')->insertGetId(['name' => '102', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '102', 'hams_room_key' => '102', 'hams_room_type' => 'guest_room']);

        $this->from('/asset-registry/register')->register(['photo' => UploadedFile::fake()->image('tv.jpg')], [$this->room, $second])->assertSessionHas('preview');
        $this->from('/asset-registry/register')->register(['keep_photo' => '1'], [$this->room])->assertSessionHasNoErrors();
        $photo = DB::table('assets')->value('image');
        $this->assertNotNull($photo);
        Storage::disk('public')->assertExists("assets/$photo");
        $this->assertSame([], Storage::disk('local')->allFiles('app/hams-photos'));
    }

    public function test_an_unchanged_shared_supplier_is_kept_on_edit()
    {
        $shared = DB::table('suppliers')->insertGetId(['name' => 'Carrier PH', 'created_at' => now()]);
        $this->register([])->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        DB::table('assets')->where('id', $asset)->update(['supplier_id' => $shared]);
        $edit = fn (string $supplier) => $this->patch("/asset-registry/$asset", ['model_id' => $this->model, 'category_id' => DB::table('models')->where('id', $this->model)->value('category_id'),
            'status_id' => DB::table('assets')->value('status_id'), 'department_id' => $this->department, 'purchase_date' => '2026-03-15',
            'supplier' => $supplier, 'version' => $this->version($asset)])->assertSessionHasNoErrors();

        $edit('Carrier PH');
        $this->assertDatabaseHas('assets', ['id' => $asset, 'supplier_id' => $shared]);
        $this->assertSame(1, DB::table('suppliers')->count());
        // A new name is still the property's own supplier.
        $edit('Daikin PH');
        $this->assertDatabaseHas('suppliers', ['name' => 'Daikin PH', 'hams_company_id' => $this->property]);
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
