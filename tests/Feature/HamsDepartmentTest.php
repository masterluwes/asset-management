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
            'category_id' => Category::factory()->create(['name' => 'Aircon', 'category_type' => 'asset'])->id])->id;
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

        foreach (['', 'E', 'TOOLONG', 'E-NG', 'é1', ['ENG']] as $code) {
            $this->post('/property-departments', ['name' => 'Front office', 'code' => $code])->assertSessionHasErrors('code');
        }
        $this->post('/property-departments', ['name' => 'Laundry', 'code' => 'hk'])->assertSessionHasErrors(['code' => 'This property already has a department with this code.']);
        $this->post('/property-departments', ['name' => ' HOUSEKEEPING ', 'code' => 'HK2'])->assertSessionHasErrors(['name' => 'This property already has a department with this name.']);
        $this->post('/property-departments', ['name' => '', 'code' => 'FO'])->assertSessionHasErrors('name');

        // Another property's ENG does not block this one.
        $this->post('/property-departments', ['name' => 'Engineering', 'code' => 'ENG'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('departments')->where('hams_code', 'ENG')->count());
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
        $this->post('/asset-registry', ['model_id' => $this->model, 'room_ids' => [$this->room], 'department_id' => $theirs])
            ->assertSessionHasErrors(['department_id' => 'Choose one of this property\'s departments.']);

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
        $this->post('/asset-registry', ['model_id' => $this->model, 'room_ids' => [$this->room], 'department_id' => $engineering])
            ->assertSessionHasNoErrors();
        $asset = (int) DB::table('assets')->value('id');
        $this->assertDatabaseHas('assets', ['id' => $asset, 'hams_department_id' => $engineering]);
        $this->get('/asset-registry')->assertSee('Engineering');
        $this->get('/property-departments')->assertOk();

        preg_match('/name="version" value="([^"]*)"/', $this->get("/asset-registry/$asset")->getContent(), $version);
        $this->patch("/asset-registry/$asset", ['model_id' => $this->model, 'status_id' => $this->status,
            'department_id' => $housekeeping, 'version' => html_entity_decode($version[1])])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assets', ['id' => $asset, 'hams_department_id' => $housekeeping]);
        $changes = json_decode(DB::table('hams_asset_history')->where('asset_id', $asset)->where('action', 'updated')->value('changes'), true);
        // MySQL JSON columns reorder keys (MariaDB and SQLite keep them), so compare the content, not the order.
        $this->assertEquals(['old' => 'Engineering', 'new' => 'Housekeeping'], $changes['Department']);
        $this->get("/asset-registry/$asset")->assertSee('Housekeeping');
    }
}
