<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Department;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

class HamsDepartmentTest extends TestCase
{
    private int $property;

    private int $model;

    private int $status;

    private int $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->model = AssetModel::factory()->create(['name' => 'Split aircon',
            'category_id' => Category::factory()->create(['name' => 'Aircon', 'category_type' => 'asset', 'hams_code' => 'AC'])->id])->id;
        $this->status = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->property = $this->property('HBR');
        $floor = DB::table('locations')->insertGetId(['name' => '1', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
        $this->room = DB::table('locations')->insertGetId(['name' => '101', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '101', 'hams_room_key' => '101', 'hams_room_type' => 'guest_room']);
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    /** The model's category and a purchase date, which registering needs (TI2-181). */
    private function kind(int $model): array
    {
        return ['category_id' => DB::table('models')->where('id', $model)->value('category_id'), 'purchase_date' => '2026-01-15'];
    }

    private function member(string $role = 'Property Admin', ?int $property = null): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($property ?? $this->property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function department(int $property, string $name, string $code): int
    {
        return DB::table('departments')->insertGetId(['name' => $name, 'hams_code' => $code, 'company_id' => $property, 'created_at' => now()]);
    }

    private function securityLog(): TestHandler
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);

        return Log::channel('security')->getLogger()->getHandlers()[0];
    }

    public function test_property_admin_adds_and_renames_departments_but_never_changes_the_code()
    {
        $this->member();

        $this->get('/property-departments')->assertOk()->assertSee('No departments yet.');
        $this->post('/property-departments', ['name' => ' Engineering ', 'code' => ' eng '])->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Department Engineering (ENG) added.');
        $id = (int) DB::table('departments')->where('hams_code', 'ENG')->value('id');
        $this->assertDatabaseHas('departments', ['id' => $id, 'name' => 'Engineering', 'company_id' => $this->property]);

        $this->patch("/property-departments/$id", ['name' => 'Engineering and Maintenance', 'code' => 'XX'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('departments', ['id' => $id, 'name' => 'Engineering and Maintenance', 'hams_code' => 'ENG']);
        $this->get('/property-departments')->assertSee('Engineering and Maintenance')->assertSee('ENG');
    }

    public function test_codes_and_names_are_checked_and_unique_within_the_property_only()
    {
        $this->department($this->property, 'Housekeeping', 'HK');
        $this->department($this->property('OTH'), 'Engineering', 'ENG');
        $this->member();

        foreach (['', 'E', 'ENGIN', 'E-NG', 'EN1', 'é', ['ENG']] as $code) {
            $this->post('/property-departments', ['name' => 'Front office', 'code' => $code])->assertSessionHasErrors('code');
        }
        $this->post('/property-departments', ['name' => 'Laundry', 'code' => 'hk'])->assertSessionHasErrors(['code' => 'This property already has a department with this code.']);
        $this->post('/property-departments', ['name' => ' HOUSEKEEPING ', 'code' => 'HSK'])->assertSessionHasErrors(['name' => 'This property already has a department with this name.']);
        $this->post('/property-departments', ['name' => '', 'code' => 'FO'])->assertSessionHasErrors('name');

        // Each problem shows once: beside the Add form's field, or above the list when a row was renamed.
        $page = $this->from('/property-departments')->followingRedirects()->post('/property-departments', ['name' => 'housekeeping', 'code' => 'HSK'])->getContent();
        $this->assertSame(1, substr_count($page, 'already has a department with this name'));
        $this->post('/property-departments', ['name' => 'Front office', 'code' => 'FO'])->assertSessionHasNoErrors();
        $front = DB::table('departments')->where('hams_code', 'FO')->value('id');
        $page = $this->from('/property-departments')->followingRedirects()->patch("/property-departments/$front", ['name' => 'Housekeeping'])->getContent();
        $this->assertSame(1, substr_count($page, 'already has a department with this name'));

        // Another property's ENG does not block this one.
        $this->post('/property-departments', ['name' => 'Engineering', 'code' => 'ENG'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('departments')->where('hams_code', 'ENG')->count());
    }

    public function test_a_refused_department_form_opens_again_with_what_was_typed()
    {
        $this->member();
        $this->department($this->property, 'Engineering', 'ENG');
        $kitchen = $this->department($this->property, 'Kitchen', 'KIT');

        $page = $this->from('/property-departments')->followingRedirects()
            ->patch("/property-departments/$kitchen", ['name' => 'Engineering', 'renaming' => $kitchen])->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<dialog id="rename-'.$kitchen.'"[^>]* data-open.*?value="Engineering"\s+aria-invalid="true".*?class="error">This property already has a department with this name/s', $page);
        $this->assertSame(1, substr_count($page, ' data-open '));
        $this->assertSame(1, substr_count($page, 'already has a department with this name'));

        $page = $this->from('/property-departments')->followingRedirects()
            ->post('/property-departments', ['name' => 'Garden', 'code' => 'ENG'])->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<dialog id="add-department"[^>]* data-open.*?value="Garden".*?class="error">This property already has a department with this code/s', $page);
        $this->assertSame(1, substr_count($page, ' data-open '));
    }

    public function test_only_property_admins_reach_departments()
    {
        $id = $this->department($this->property, 'Engineering', 'ENG');

        foreach (['Staff', 'Maintenance Personnel'] as $role) {
            $this->member($role);
            $this->get('/property-departments')->assertForbidden();
            $this->post('/property-departments', ['name' => 'Front office', 'code' => 'FO'])->assertForbidden();
            $this->patch("/property-departments/$id", ['name' => 'Renamed'])->assertForbidden();
        }
        $this->assertDatabaseMissing('departments', ['hams_code' => 'FO']);
        $this->assertDatabaseHas('departments', ['id' => $id, 'name' => 'Engineering']);
        $this->member();
        $this->patch('/property-departments/99999999999999999999', ['name' => 'X'])->assertNotFound();
    }

    public function test_another_propertys_department_is_not_found_and_logged()
    {
        $theirs = $this->department($this->property('OTH'), 'Engineering', 'ENG');
        $log = $this->securityLog();
        $intruder = $this->member();

        $this->patch("/property-departments/$theirs", ['name' => 'Taken over'])->assertNotFound();
        $this->post('/asset-registry', ['model_id' => $this->model, ...$this->kind($this->model), 'room_ids' => [$this->room], 'department_id' => $theirs])
            ->assertSessionHasErrors(['department_id' => 'Choose one of this property\'s active departments.']);

        $this->assertDatabaseHas('departments', ['id' => $theirs, 'name' => 'Engineering']);
        $this->assertDatabaseCount('assets', 0);
        $this->assertCount(2, array_filter($log->getRecords(), fn (LogRecord $record) => $record->context['user_id'] === $intruder->id
            && $record->context['model'] === Department::class && $record->context['ids'] === [$theirs]));
    }

    public function test_an_asset_is_registered_with_a_department_and_can_change_it()
    {
        $engineering = $this->department($this->property, 'Engineering', 'ENG');
        $housekeeping = $this->department($this->property, 'Housekeeping', 'HK');
        $this->member();

        $this->get('/asset-registry/register')->assertOk()->assertSee('Engineering (ENG)')->assertSee('Housekeeping (HK)');
        $this->post('/asset-registry', ['model_id' => $this->model, ...$this->kind($this->model), 'room_ids' => [$this->room], 'department_id' => $engineering])
            ->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        $this->assertDatabaseHas('assets', ['id' => $asset, 'hams_department_id' => $engineering]);
        $this->get('/asset-registry')->assertSee('Engineering');
        $this->get('/property-departments')->assertOk();

        preg_match('/name="version" value="([^"]*)"/', $this->get("/asset-registry/$asset/edit")->getContent(), $version);
        $this->patch("/asset-registry/$asset", ['model_id' => $this->model, ...$this->kind($this->model), 'status_id' => $this->status,
            'department_id' => $housekeeping, 'version' => html_entity_decode($version[1])])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assets', ['id' => $asset, 'hams_department_id' => $housekeeping]);
        $changes = json_decode(DB::table('hams_asset_history')->where('asset_id', $asset)->where('action', 'updated')->value('changes'), true);
        // MySQL JSON columns reorder keys (MariaDB and SQLite keep them), so compare the content, not the order.
        $this->assertEquals(['old' => 'Engineering', 'new' => 'Housekeeping'], $changes['Department']);
        $this->get("/asset-registry/$asset")->assertSee('Housekeeping');
    }

    public function test_the_empty_page_offers_the_starter_list_and_it_adds_only_what_is_missing()
    {
        $this->member();
        $this->get('/property-departments')->assertOk()->assertSee('Add the starter list')->assertSee('Front Office (FO)');

        $this->post('/property-departments/starter')->assertSessionHas('success', '8 starter departments added.');
        $this->assertSame(['ACC', 'ENG', 'EXEC', 'FB', 'FO', 'HK', 'IT', 'SEC'],
            DB::table('departments')->where('company_id', $this->property)->orderBy('hams_code')->pluck('hams_code')->all());
        $this->get('/property-departments')->assertDontSee('Add the starter list')->assertSee('F&amp;B', false);
        $this->post('/property-departments/starter')->assertSessionHas('success', 'All starter departments are already here.');

        // A property that already named one differently keeps it; only the missing ones are added.
        $other = $this->property('OTH');
        $this->department($other, 'House Keeping', 'HK');
        $this->member('Property Admin', $other);
        $this->post('/property-departments/starter')->assertSessionHas('success', '7 starter departments added.');
        $this->assertSame(1, DB::table('departments')->where('company_id', $other)->where('hams_code', 'HK')->count());
    }

    public function test_a_deactivated_department_stays_on_its_assets_but_is_not_offered_for_new_ones()
    {
        $engineering = $this->department($this->property, 'Engineering', 'ENG');
        $this->member();
        $this->post('/asset-registry', ['model_id' => $this->model, ...$this->kind($this->model), 'room_ids' => [$this->room], 'department_id' => $engineering])->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');

        $this->patch("/property-departments/$engineering/active", ['active' => 0])->assertSessionHas('success', 'Department Engineering deactivated.');
        $this->get('/property-departments')->assertSee('Inactive')->assertSee('Reactivate');
        $this->get('/asset-registry/register')->assertDontSee('Engineering (ENG)');
        $this->post('/asset-registry', ['model_id' => $this->model, ...$this->kind($this->model), 'room_ids' => [$this->room], 'department_id' => $engineering])
            ->assertSessionHasErrors('department_id');

        // The asset keeps it, and can still be saved with it.
        $this->get("/asset-registry/$asset/edit")->assertSee('Engineering (ENG) · Inactive');
        preg_match('/name="version" value="([^"]*)"/', $this->get("/asset-registry/$asset/edit")->getContent(), $version);
        $this->patch("/asset-registry/$asset", ['model_id' => $this->model, ...$this->kind($this->model), 'status_id' => $this->status, 'name' => 'Lobby aircon',
            'department_id' => $engineering, 'version' => html_entity_decode($version[1])])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $asset, 'hams_department_id' => $engineering, 'name' => 'Lobby aircon']);

        $this->patch("/property-departments/$engineering/active", ['active' => 1])->assertSessionHas('success', 'Department Engineering reactivated.');
        $this->get('/asset-registry/register')->assertSee('Engineering (ENG)');
        $this->patch("/property-departments/$engineering/active", ['active' => 'maybe'])->assertSessionHasErrors('active');
    }

    public function test_the_super_admin_sets_each_asset_type_code_once()
    {
        $aircon = (int) DB::table('models')->where('id', $this->model)->value('category_id');
        DB::table('categories')->where('id', $aircon)->update(['hams_code' => null]);
        $tv = Category::factory()->create(['name' => 'Television', 'category_type' => 'asset'])->id;

        $this->member();
        $this->get('/asset-types')->assertForbidden();
        $this->patch('/asset-types', ['codes' => [$aircon => 'AC']])->assertForbidden();

        $superAdmin = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $superAdmin->groups()->attach(Group::firstOrCreate(['name' => 'Super Admin'], ['permissions' => '{}']));
        $this->flushSession();
        $this->actingAs($superAdmin);

        $this->get('/asset-types')->assertOk()->assertSee('Aircon')->assertSee('Television');
        $save = fn (array $codes) => $this->patch('/asset-types', ['codes' => $codes]);
        $save([$aircon => '', $tv => ' '])->assertSessionHasErrors(['codes' => 'Type at least one code before saving.']);
        // One wrong code saves none of them, and the message goes to its own box.
        $save([$aircon => 'AC', $tv => 'A1'])->assertSessionHasErrors('codes.'.$tv)->assertSessionDoesntHaveErrors('codes.'.$aircon);
        $save([$aircon => 'AC', $tv => 'ac'])->assertSessionHasErrors(['codes.'.$tv => 'Another asset type already has this code.']);
        $this->assertDatabaseHas('categories', ['id' => $aircon, 'hams_code' => null]);
        // A type left empty stays without a code.
        $save([$aircon => ' ac ', $tv => ''])->assertSessionHasNoErrors()->assertSessionHas('success', '1 code saved.');
        $save([$tv => 'AC'])->assertSessionHasErrors(['codes.'.$tv => 'Another asset type already has this code.']);
        $save([$aircon => 'AIR'])->assertSessionHasErrors(['codes.'.$aircon => 'This asset type already has a code, and it cannot change.']);
        $this->assertDatabaseHas('categories', ['id' => $aircon, 'hams_code' => 'AC']);
        $this->assertDatabaseHas('categories', ['id' => $tv, 'hams_code' => null]);
        $save([99999999 => 'XX'])->assertNotFound();
    }

    public function test_starter_asset_types_get_their_codes_from_the_seeder()
    {
        DB::table('categories')->update(['hams_code' => null]);
        $this->seed(\Database\Seeders\HamsModelSeeder::class);
        $this->seed(\Database\Seeders\HamsModelSeeder::class);

        $codes = DB::table('categories')->whereIn('name', ['Air conditioner', 'Television', 'Minibar'])->pluck('hams_code', 'name')->all();
        $this->assertSame(['Air conditioner' => 'AC', 'Minibar' => 'MB', 'Television' => 'TV'], collect($codes)->sortKeys()->all());
        $this->assertSame(count(\Database\Seeders\HamsModelSeeder::CODES), count(array_unique(\Database\Seeders\HamsModelSeeder::CODES)));
    }
}
