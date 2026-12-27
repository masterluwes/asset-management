<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Assets that staff find during an inspection, and corrections of an inspection. */
class HamsFoundAssetTest extends TestCase
{
    private int $property;

    private int $floor;

    private int $room;

    private int $otherRoom;

    private int $sofa;

    private int $lamp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->property = DB::table('companies')->insertGetId(['name' => 'Harbor House', 'property_code' => 'HBR', 'property_active' => 1, 'created_at' => now()]);
        $this->floor = DB::table('locations')->insertGetId(['name' => '3', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
        $this->room = $this->newRoom('309');
        $this->otherRoom = $this->newRoom('405');
        Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use']);
        Statuslabel::factory()->archived()->create(['name' => 'Retired']);
        DB::table('departments')->insert(['name' => 'Housekeeping', 'hams_code' => 'HK', 'company_id' => $this->property, 'created_at' => now()]);
        $this->sofa = $this->newModel('Sofa', 'SOFA');
        $this->lamp = $this->newModel('Floor lamp', 'FLMP');
    }

    private function newRoom(string $number, ?int $property = null): int
    {
        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $property ?? $this->property, 'parent_id' => $this->floor, 'hams_type' => 'room',
            'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => 'guest_room']);
    }

    private function newModel(string $type, string $code): int
    {
        $category = DB::table('categories')->insertGetId(['name' => $type, 'category_type' => 'asset', 'hams_code' => $code, 'hams_area' => 'bedroom', 'created_at' => now()]);

        return DB::table('models')->insertGetId(['name' => $type.' model', 'category_id' => $category, 'created_at' => now()]);
    }

    private function member(string $role, ?int $property = null): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $role], ['permissions' => '{}']));
        $user->companies()->attach($property ?? $this->property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function asset(int $room, string $tag, ?int $model = null): int
    {
        return DB::table('assets')->insertGetId(['asset_tag' => $tag, 'model_id' => $model ?? $this->sofa, 'status_id' => Statuslabel::where('name', 'In use')->value('id'),
            'company_id' => $this->property, 'location_id' => $room, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function openChecklist(): int
    {
        $this->post(route('hams.inspections.open', $this->room));

        return (int) DB::table('hams_room_checklists')->max('id');
    }

    private function add(int $checklist, array $fields = [])
    {
        return $this->post("/inspections/checklists/$checklist/add", $fields + ['token' => (string) Str::uuid(), 'source' => 'new', 'model' => $this->sofa,
            'type' => DB::table('models')->where('id', $fields['model'] ?? $this->sofa)->value('category_id')]);
    }

    public function test_staff_add_a_found_asset_once_to_their_open_checklist_and_the_property_admin_checks_it()
    {
        $this->asset($this->room, 'HBR-HK-SOFA-0001');
        $this->member('Staff');
        $checklist = $this->openChecklist();
        $this->get("/inspections/checklists/$checklist")->assertOk()->assertSee('Something here is not on the list?');
        $this->get("/inspections/checklists/$checklist/add")->assertOk()->assertSee(['Another sofa', 'Floor lamp']);
        foreach ([$this->sofa => 'Sofa 2 of 2', $this->lamp => 'Where is it from?'] as $model => $text) {
            $this->get("/inspections/checklists/$checklist/add?type=".DB::table('models')->where('id', $model)->value('category_id'))->assertOk()->assertSee($text);
        }
        $token = (string) Str::uuid();
        $this->add($checklist, ['token' => $token, 'serial' => 'SN-1'])->assertRedirectContains('/added/');
        $this->add($checklist, ['token' => $token, 'serial' => 'SN-1'])->assertRedirectContains('/added/');

        $added = DB::table('assets')->where('asset_tag', 'HBR-HK-SOFA-0002')->first();
        $this->assertSame([2, $this->room, 'SN-1'], [DB::table('assets')->count(), (int) $added->location_id, $added->serial]);
        $this->get("/inspections/checklists/$checklist")->assertSeeInOrder(['Sofa 1 of 2', 'Sofa 2 of 2', 'HBR-HK-SOFA-0002']);
        $this->post("/inspections/checklists/$checklist", ['results' => [DB::table('assets')->min('id') => 'working', $added->id => 'working']])->assertSessionHas('success');
        // Adding during an inspection does not open the asset registry to Staff.
        $this->get('/asset-registry/added-by-staff')->assertForbidden();
        $this->add($checklist)->assertNotFound();

        $this->member('Property Admin');
        $this->get('/asset-registry')->assertSee('Staff added 1 asset during an inspection.');
        $this->get('/asset-registry/added-by-staff')->assertOk()->assertSeeInOrder(['309', 'Sofa', 'HBR-HK-SOFA-0002', 'New in this room']);
        $this->post('/asset-registry/added-by-staff/'.DB::table('hams_found_assets')->value('id').'/right')->assertRedirect('/asset-registry/added-by-staff');
        $this->get('/asset-registry/added-by-staff')->assertSee('Nothing to check');
    }

    public function test_other_codes_for_the_usual_departments_work_and_a_type_without_one_says_so_first()
    {
        DB::table('departments')->update(['hams_code' => 'HSK']);
        $safe = $this->newModel('In-room safe', 'SAFE');
        $type = fn (int $model) => DB::table('models')->where('id', $model)->value('category_id');
        $this->asset($this->room, 'HBR-1');
        $this->member('Staff');
        $checklist = $this->openChecklist();

        $this->get("/inspections/checklists/$checklist/add?type=".$type($this->sofa))->assertOk();
        $this->get("/inspections/checklists/$checklist/add")->assertSee('Needs a department first');
        $this->get("/inspections/checklists/$checklist/add?type=".$type($safe))->assertRedirect("/inspections/checklists/$checklist/add")->assertSessionHasErrors('type');

        $this->member('Property Admin');
        $this->get('/floors-and-rooms/asset-list')->assertSee('1 asset type has no department yet');
    }

    public function test_an_asset_from_another_room_is_only_ever_moved_into_the_inspected_room()
    {
        $sofa = $this->asset($this->otherRoom, 'HBR-HK-SOFA-0012');
        $lamp = $this->asset($this->otherRoom, 'HBR-HK-FLMP-0001', $this->lamp);
        $this->member('Staff');
        $checklist = $this->openChecklist();
        $this->add($checklist, ['source' => 'moved'])->assertSessionHasErrors('asset');
        $this->add($checklist, ['source' => 'moved', 'asset' => $lamp])->assertSessionHasErrors('asset');
        $this->add($checklist, ['source' => 'moved', 'asset' => $sofa])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $sofa, 'location_id' => $this->room, 'asset_tag' => 'HBR-HK-SOFA-0012']);
        $this->assertDatabaseHas('hams_asset_history', ['asset_id' => $sofa, 'action' => 'moved', 'reason' => 'Found during an inspection']);
        $this->assertSame([2, 0], [DB::table('assets')->count(), DB::table('hams_found_assets')->whereNull('checked_at')->count()]);
        $this->post(route('hams.assets.move', $sofa), ['room_id' => $this->otherRoom, 'version' => 'x'])->assertForbidden();
    }

    public function test_adding_is_refused_when_switched_off_and_on_someone_elses_checklist_or_property()
    {
        $foreign = DB::table('companies')->insertGetId(['name' => 'Hotel MNL', 'property_code' => 'MNL', 'property_active' => 1, 'created_at' => now()]);
        $this->member('Staff');
        $checklist = $this->openChecklist();
        $this->member('Staff');
        $this->add($checklist)->assertNotFound();
        $this->member('Staff', $foreign);
        $this->add($checklist)->assertNotFound();
        $this->get('/asset-registry/added-by-staff')->assertForbidden();

        $this->member('Property Admin');
        $this->patch('/inspections/interval', ['interval' => 30, 'staff_add_assets' => 0])->assertSessionHasNoErrors();
        $this->member('Staff');
        $checklist = $this->openChecklist();
        $this->get("/inspections/checklists/$checklist")->assertDontSee('Something here is not on the list?');
        $this->add($checklist)->assertForbidden();
        $this->assertSame(0, DB::table('assets')->count());
    }

    public function test_the_property_admin_fixes_a_wrong_addition_and_the_mistake_is_left_out_of_counts()
    {
        $old = $this->asset($this->otherRoom, 'HBR-HK-SOFA-0001');
        $ids = [];
        $this->member('Staff');
        $checklist = $this->openChecklist();
        foreach ([1, 2, 3] as $ignored) {
            $this->add($checklist, ['source' => 'unsure']);
            $ids[] = (int) DB::table('hams_found_assets')->max('id');
        }
        $this->member('Property Admin', DB::table('companies')->insertGetId(['name' => 'Hotel MNL', 'property_code' => 'MNL', 'property_active' => 1, 'created_at' => now()]));
        $this->post("/asset-registry/added-by-staff/$ids[0]/fix", ['fix' => 'gone'])->assertNotFound();

        $this->member('Property Admin');
        $fix = fn (int $id, array $fields) => $this->post("/asset-registry/added-by-staff/$id/fix", $fields);
        $fix($ids[0], ['fix' => 'same'])->assertSessionHasErrors('asset');
        $fix($ids[0], ['fix' => 'same', 'asset' => $old])->assertSessionHasNoErrors();
        $fix($ids[1], ['fix' => 'type', 'model' => $this->lamp])->assertSessionHasNoErrors();
        $fix($ids[2], ['fix' => 'gone'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $old, 'location_id' => $this->room]);
        $this->assertDatabaseHas('assets', ['asset_tag' => 'HBR-HK-FLMP-0001', 'location_id' => $this->room]);
        $this->assertSame([3, 0], [DB::table('assets')->where('hams_mistake', true)->count(), DB::table('hams_found_assets')->whereNull('checked_at')->count()]);
        $this->assertDatabaseHas('hams_asset_history', ['action' => 'retired', 'reason' => 'Added by mistake']);
    }

    public function test_a_wrong_inspection_is_corrected_by_a_new_one_and_both_stay()
    {
        $sofa = $this->asset($this->room, 'HBR-HK-SOFA-0001');
        $ana = $this->member('Staff');
        $this->post('/inspections/checklists/'.$this->openChecklist(), ['results' => [$sofa => 'missing']]);
        $first = (int) DB::table('hams_inspections')->value('id');
        $this->member('Staff');
        $this->get("/inspections/$first")->assertDontSee('Correct this inspection');
        $this->post("/inspections/$first/correct")->assertForbidden();

        $this->actingAs($ana);
        $this->get("/inspections/$first")->assertSee('Correct this inspection');
        $page = $this->followingRedirects()->post("/inspections/$first/correct")->assertSee('You are correcting the inspection of');
        $this->assertMatchesRegularExpression('/value="missing"\s+checked/', $page->getContent());
        $this->post('/inspections/checklists/'.DB::table('hams_room_checklists')->max('id'), ['results' => [$sofa => 'working']]);
        $this->assertDatabaseHas('hams_inspections', ['corrects_id' => $first]);
        $this->assertDatabaseHas('hams_inspection_results', ['inspection_id' => $first, 'result' => 'missing']);
        $this->get("/inspections/$first")->assertSee('See the correction')->assertDontSee('Correct this inspection');
        $this->post("/inspections/$first/correct")->assertForbidden();
        // The same day, the next one to open the room is told so.
        $this->get('/inspections/checklists/'.$this->openChecklist())->assertSee('Already inspected today at');
    }

    public function test_after_an_inspection_the_next_due_room_on_the_floor_is_offered()
    {
        $sofa = $this->asset($this->room, 'HBR-HK-SOFA-0001');
        $this->asset($this->otherRoom, 'HBR-HK-SOFA-0002');
        $this->asset($this->newRoom('301'), 'HBR-HK-SOFA-0003');
        $this->member('Staff');
        $checklist = $this->openChecklist();
        $this->followingRedirects()->post("/inspections/checklists/$checklist", ['results' => [$sofa => 'working']])
            ->assertSee(['Room 309 inspection submitted.', 'Next room: 405.']);
    }
}
