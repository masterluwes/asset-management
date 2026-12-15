<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HamsRoomChecklistTest extends TestCase
{
    private int $television;

    private int $minibar;

    private int $ready;

    private int $retired;

    private int $property;

    private int $floor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->television = AssetModel::factory()->create(['name' => 'Samsung 43"',
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset'])->id])->id;
        $this->minibar = AssetModel::factory()->create(['name' => 'Dometic Mini',
            'category_id' => Category::factory()->create(['name' => 'Minibar', 'category_type' => 'asset'])->id])->id;
        $this->ready = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->retired = Statuslabel::factory()->archived()->create(['name' => 'Retired'])->id;
        $this->property = $this->property('MNL');
        $this->floor = $this->floor($this->property, 'Floor 3');
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    private function member(int $property, string $role = 'Staff', string $name = 'Ana'): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}', 'first_name' => $name, 'last_name' => 'Cruz']);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function floor(int $property, string $name): int
    {
        return DB::table('locations')->insertGetId(['name' => $name, 'company_id' => $property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
    }

    private function room(string $number, array $extra = [], ?int $property = null, ?int $floor = null): int
    {
        return DB::table('locations')->insertGetId($extra + ['name' => $number, 'company_id' => $property ?? $this->property,
            'parent_id' => $floor ?? $this->floor, 'hams_type' => 'room', 'hams_room_number' => $number,
            'hams_room_key' => $number, 'hams_room_type' => 'guest_room']);
    }

    private function asset(int $room, string $tag, array $extra = []): int
    {
        return DB::table('assets')->insertGetId($extra + ['asset_tag' => $tag, 'company_id' => $this->property, 'location_id' => $room,
            'model_id' => $this->television, 'status_id' => $this->ready, 'created_at' => now()]);
    }

    private function inspected(int $room, string $when): void
    {
        DB::table('hams_inspections')->insert(['company_id' => $this->property, 'room_id' => $room, 'checklist_id' => random_int(1, 1_000_000),
            'inspector_id' => 1, 'inspector_name' => 'Someone', 'submitted_at' => $when]);
    }

    private function open(int $room): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('hams.inspections.open', $room));
    }

    public function test_the_checklist_lists_every_active_asset_of_the_room_grouped_by_type_then_tag(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $otherRoom = $this->room('302');
        $this->asset($room, 'TV-10');
        $this->asset($room, 'TV-9');
        $this->asset($room, 'MB-1', ['model_id' => $this->minibar, 'hams_old_label' => 'OLD-77']);
        $this->asset($room, 'TV-1', ['status_id' => $this->retired]);
        $this->asset($room, 'TV-2', ['deleted_at' => now()]);
        $this->asset($otherRoom, 'TV-3');

        $response = $this->followingRedirects()->open($room)->assertOk();

        $response->assertSeeInOrder(['Minibar', 'MB-1', 'Dometic Mini', 'OLD-77', 'Television', 'TV-9', 'TV-10']);
        $response->assertDontSee('TV-1<')->assertDontSee('TV-2')->assertDontSee('TV-3');
    }

    public function test_the_checklist_remembers_the_assets_it_loaded(): void
    {
        $user = $this->member($this->property);
        $room = $this->room('301');
        $second = $this->asset($room, 'TV-2');
        $first = $this->asset($room, 'TV-1');

        $this->open($room)->assertRedirect();

        $checklist = DB::table('hams_room_checklists')->sole();
        $this->assertSame([$first, $second], json_decode($checklist->asset_ids, true));
        $this->assertSame($user->id, (int) $checklist->opened_by);
        $this->assertSame($room, (int) $checklist->room_id);
    }

    public function test_an_empty_room_says_so_and_offers_nothing_to_submit(): void
    {
        $this->member($this->property);

        $this->followingRedirects()->open($this->room('301'))->assertOk()->assertSee('No assets in this room');
    }

    public function test_the_room_picker_shows_last_inspected_and_due_and_hides_out_of_service_rooms(): void
    {
        $this->member($this->property);
        $never = $this->room('301');
        $recent = $this->room('302');
        $overdue = $this->room('303');
        $this->room('304', ['hams_out_of_service' => true]);
        $this->room('305', ['deleted_at' => now()]);
        $this->inspected($recent, now()->subDays(3));
        $this->inspected($overdue, now()->subDays(31));

        $rooms = $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->assertOk()->viewData('rooms')->keyBy('id');

        $this->assertSame([$never, $recent, $overdue], $rooms->keys()->all());
        $this->assertTrue($rooms[$never]->due);
        $this->assertNull($rooms[$never]->last_inspected_at);
        $this->assertFalse($rooms[$recent]->due);
        $this->assertTrue($rooms[$overdue]->due);
    }

    public function test_the_property_admin_can_change_the_inspection_interval(): void
    {
        $this->member($this->property, 'Property Admin');
        $room = $this->room('301');
        $this->inspected($room, now()->subDays(10));

        $this->patch(route('hams.inspections.interval'), ['interval' => 7])->assertRedirect();

        $this->assertSame(7, (int) DB::table('companies')->where('id', $this->property)->value('hams_inspection_interval_days'));
        $this->assertTrue($this->get(route('hams.inspections.index', ['floor' => $this->floor]))->viewData('rooms')->first()->due);
        $this->patch(route('hams.inspections.interval'), ['interval' => 0])->assertSessionHasErrors('interval');
    }

    public function test_staff_cannot_change_the_inspection_interval(): void
    {
        $this->member($this->property);

        $this->patch(route('hams.inspections.interval'), ['interval' => 7])->assertForbidden();
        $this->assertSame(30, (int) DB::table('companies')->where('id', $this->property)->value('hams_inspection_interval_days'));
    }

    public function test_a_warning_names_who_opened_the_same_room_in_the_last_30_minutes(): void
    {
        $room = $this->room('301');
        $this->member($this->property, 'Staff', 'Ben');
        $this->open($room);
        DB::table('hams_room_checklists')->insert(['company_id' => $this->property, 'room_id' => $room, 'opened_by' => 999,
            'opened_by_name' => 'Old Opener', 'asset_ids' => '[]', 'opened_at' => now()->subMinutes(45)]);

        $this->member($this->property, 'Staff', 'Ana');

        $this->followingRedirects()->open($room)->assertOk()->assertSee('Ben Cruz')->assertDontSee('Old Opener');
    }

    public function test_out_of_service_and_other_property_rooms_cannot_be_opened(): void
    {
        $this->member($this->property);
        $otherProperty = $this->property('CEB');
        $foreignRoom = $this->room('301', [], $otherProperty, $this->floor($otherProperty, 'Floor 1'));

        $this->open($this->room('309', ['hams_out_of_service' => true]))->assertNotFound();
        $this->open($foreignRoom)->assertNotFound();
        $this->assertDatabaseCount('hams_room_checklists', 0);
    }

    public function test_a_checklist_opened_by_someone_else_cannot_be_viewed(): void
    {
        $this->member($this->property, 'Staff', 'Ben');
        $this->open($this->room('301'));
        $checklist = DB::table('hams_room_checklists')->value('id');

        $this->member($this->property, 'Staff', 'Ana');

        $this->get(route('hams.inspections.checklist', $checklist))->assertNotFound();
    }

    public function test_maintenance_personnel_cannot_open_room_checklists(): void
    {
        $this->member($this->property, 'Maintenance Personnel');
        $room = $this->room('301');

        $this->get(route('hams.inspections.index'))->assertForbidden();
        $this->open($room)->assertForbidden();
    }

    public function test_the_property_admin_can_open_a_room_checklist(): void
    {
        $this->member($this->property, 'Property Admin');

        $this->open($this->room('301'))->assertRedirect();
        $this->assertDatabaseCount('hams_room_checklists', 1);
    }
}
