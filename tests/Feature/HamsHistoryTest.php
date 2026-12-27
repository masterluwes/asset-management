<?php

namespace Tests\Feature;

use App\Helpers\HamsTime;
use App\Http\Controllers\HamsAssetRecordController;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HamsHistoryTest extends TestCase
{
    private Company $property;

    private User $propertyAdmin;

    private int $floor;

    private int $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->property = Company::factory()->create(['name' => 'Harbor House']);
        $this->propertyAdmin = $this->member('Property Admin', $this->property, ['first_name' => 'Ana', 'last_name' => 'Reyes']);
        $this->floor = $this->place(['name' => 'Floor 1', 'hams_type' => 'floor']);
        $this->room = $this->place(['name' => 'Room 101', 'hams_type' => 'room', 'hams_room_number' => '101', 'parent_id' => $this->floor]);
    }

    private function member(string $group, ?Company $company = null, array $attributes = []): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create($attributes + ['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    private function place(array $attributes, ?Company $company = null): int
    {
        return DB::table('locations')->insertGetId($attributes + ['company_id' => ($company ?? $this->property)->id, 'created_at' => now()]);
    }

    private function assetEntry(array $attributes = []): int
    {
        $asset = $attributes['asset_id'] ?? Asset::factory()->create(['company_id' => $this->property->id, 'location_id' => $this->room, 'asset_tag' => 'HH-0001', 'name' => 'Minibar'])->id;

        return DB::table('hams_asset_history')->insertGetId($attributes + [
            'company_id' => $this->property->id, 'asset_id' => $asset, 'actor_id' => $this->propertyAdmin->id,
            'actor_name' => $this->propertyAdmin->username, 'role' => 'Property Admin', 'action' => 'moved',
            'changes' => json_encode(['Room' => ['old' => 'Floor 1 · 101', 'new' => 'Floor 1 · 102']]),
            'reason' => 'Guest request', 'created_at' => now(),
        ]);
    }

    private function roomEntry(array $attributes = []): int
    {
        return DB::table('hams_location_history')->insertGetId($attributes + [
            'company_id' => $this->property->id, 'location_id' => $this->room, 'actor_id' => $this->propertyAdmin->id,
            'actor_name' => $this->propertyAdmin->username, 'role' => 'Property Admin', 'action' => 'Room renamed',
            'old_value' => json_encode(['name' => 'Room 101']), 'new_value' => json_encode(['name' => 'Ocean Room']), 'created_at' => now(),
        ]);
    }

    public function test_property_admin_sees_who_did_what_in_their_property_newest_first()
    {
        $this->assetEntry(['created_at' => now()->subDay()]);
        $this->roomEntry();

        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))
            ->assertOk()
            ->assertSeeInOrder(['Room renamed', 'Room 101', 'Moved', 'HH-0001', 'Minibar'])
            ->assertSee('Ana Reyes')
            ->assertSee('Property Admin')
            ->assertSee(HamsTime::date(now()))
            ->assertSee(trans('hams.history.times_in', ['zone' => 'Manila time']));
    }

    public function test_opening_an_entry_shows_old_and_new_values_in_plain_words()
    {
        $this->assetEntry(['changes' => json_encode(['Room' => ['old' => 'Floor 1 · 101', 'new' => 'Floor 1 · 102'], 'meta' => ['status_id' => 7]])]);
        $this->roomEntry();

        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))
            ->assertSeeInOrder(['Floor 1 · 101', 'Floor 1 · 102'])
            ->assertSeeInOrder(['Name', 'Room 101', 'Ocean Room'])
            ->assertSee('Guest request')
            ->assertDontSee('status_id');
    }

    public function test_codes_flags_dates_and_people_read_in_plain_words()
    {
        $this->roomEntry(['action' => 'Room created', 'old_value' => null, 'new_value' => json_encode(['floor' => 'Floor 1', 'number' => '101', 'type' => 'guest_room'])]);
        $this->roomEntry(['action' => 'Room set out of service', 'old_value' => json_encode(['name' => '101', 'out_of_service' => false]),
            'new_value' => json_encode(['name' => '101', 'out_of_service' => true])]);
        $this->roomEntry(['action' => 'Floor created', 'location_id' => $this->floor, 'old_value' => null, 'new_value' => json_encode(['name' => 'Floor 1', 'sort_order' => 3])]);
        $this->assetEntry(['action' => 'retired', 'changes' => json_encode(['Retired on' => ['old' => null, 'new' => '2026-12-16'], 'meta' => ['status_id' => 4]])]);

        $page = $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))->assertOk();
        $page->assertSeeInOrder([trans('hams/locations.room_type'), '—', trans('hams/locations.types.guest_room')])
            ->assertSeeInOrder([trans('hams/locations.status'), trans('hams/locations.in_service'), trans('hams/locations.out_of_service')])
            ->assertSeeInOrder([trans('hams/locations.display_order'), '—', '3'])
            ->assertSeeInOrder(['Retired on', '—', 'Dec 16, 2026'])
            ->assertDontSee('guest_room')->assertDontSee('Out of service</td><td>')->assertDontSee('2026-12-16');

        // The Super Admin revoking a Property Admin names the person, who stays named after the revoke.
        $superAdmin = $this->member('Super Admin');
        $this->propertyAdmin->forceFill(['activated' => 0])->saveQuietly();
        DB::table('hams_property_history')->insert(['company_id' => $this->property->id, 'actor_id' => $superAdmin->id,
            'actor_name' => $superAdmin->username, 'role' => 'Super Admin', 'action' => 'Access revoked',
            'old_value' => json_encode(['user_id' => $this->propertyAdmin->id, 'active' => true]),
            'new_value' => json_encode(['user_id' => $this->propertyAdmin->id, 'active' => false]), 'reason' => 'Left', 'created_at' => now()]);
        DB::table('hams_property_history')->insert(['company_id' => $this->property->id, 'actor_id' => $superAdmin->id,
            'actor_name' => $superAdmin->username, 'role' => 'Super Admin', 'action' => 'Switched off',
            'old_value' => json_encode(['property_active' => true]), 'new_value' => json_encode(['property_active' => false]), 'created_at' => now()]);

        $this->actingAs($superAdmin)->get(route('hams.history.index'))
            ->assertSeeInOrder([trans('hams.history.person'), 'Ana Reyes '.trans('hams.history.access_revoked')])
            ->assertSeeInOrder([trans('hams.history.access'), trans('hams.statuses.active'), trans('hams.statuses.revoked')])
            ->assertSeeInOrder([trans('hams.status'), trans('hams.history.property_on'), trans('hams.history.property_off')]);
    }

    public function test_the_list_counts_entries_names_floors_and_only_offers_what_changed_when_there_is_something()
    {
        $numbered = $this->place(['name' => '3', 'hams_type' => 'floor']);
        $this->roomEntry(['action' => 'Floor created', 'location_id' => $numbered, 'old_value' => null, 'new_value' => null]);
        $this->assetEntry(['action' => 'registered', 'summary' => 'HH-0001', 'changes' => null, 'reason' => null]);

        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))->assertOk()
            ->assertSee(trans_choice('hams.history.count', 2, ['count' => 2]))
            ->assertSee('Floor 3')
            ->assertSee('<span class="asset-tag">HH-0001</span>', false)
            ->assertSee(trans('hams.history.nothing_to_show'))
            ->assertDontSee('<summary>'.trans('hams.history.details').'</summary>', false);
    }

    public function test_the_room_filter_lists_rooms_in_natural_order()
    {
        foreach (['1001', '102', 'G-02', '11'] as $number) {
            $this->place(['name' => 'A '.$number, 'hams_type' => 'room', 'hams_room_number' => $number, 'parent_id' => $this->floor]);
        }
        $other = Company::factory()->create();
        $this->place(['name' => 'Room 9', 'hams_type' => 'room', 'hams_room_number' => '9', 'parent_id' => $this->place(['name' => 'Floor 9', 'hams_type' => 'floor'], $other)], $other);

        $rooms = $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))->assertOk()->viewData('options')['rooms'];
        $this->assertSame(['11', '101', '102', '1001', 'G-02'], $rooms->values()->all());
    }

    public function test_maintenance_history_says_only_repairs_show_here_and_links_to_the_problems()
    {
        $page = fn (array $filters = []) => $this->get(route('hams.history.index', $filters))->assertOk()
            ->assertSee(trans('hams.history.maintenance_empty'))->assertSee(route('hams.assets.rooms', ['state' => 'send']))
            ->assertDontSee(trans('hams.history.none_yet'))->assertDontSee(trans('hams.history.nothing'));
        $this->actingAs($this->member('Maintenance Personnel', $this->property));
        $page();
        $page(['from' => '2001-01-01']);

        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))->assertOk()->assertDontSee(trans('hams.history.maintenance_empty'));
    }

    public function test_an_empty_filtered_list_offers_to_clear_the_filters()
    {
        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index', ['from' => '2001-01-01', 'to' => '2001-01-02']))->assertOk()
            ->assertSee(trans('hams.history.nothing'))
            ->assertSee(trans('hams.history.clear_filters'))
            ->assertDontSee('<table class="sample-table history-table">', false);
    }

    public function test_account_entries_keep_the_role_the_person_had_at_the_time()
    {
        Notification::fake();
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.store'), ['first_name' => 'Mia', 'last_name' => 'Cruz', 'email' => 'mia@harborhouse.test', 'role' => 'staff']);

        // Later the Property Admin becomes Staff; the old entry still says Property Admin.
        $this->propertyAdmin->groups()->sync([Group::firstOrCreate(['name' => 'Staff'], ['permissions' => '{}'])->id]);
        $other = $this->member('Property Admin', $this->property);

        $this->actingAs($other)->get(route('hams.history.index'))
            ->assertSeeInOrder([trans('general.invited'), 'Mia Cruz'])
            ->assertSeeInOrder(['Ana Reyes', 'Property Admin', trans('general.invited')]);
    }

    public function test_revoked_people_keep_their_name_marked_and_automatic_actions_show_system()
    {
        $staff = $this->member('Staff', $this->property, ['first_name' => 'Ben', 'last_name' => 'Santos', 'activated' => 0]);
        $this->assetEntry(['actor_id' => $staff->id, 'actor_name' => $staff->username, 'role' => 'Staff', 'action' => 'edited']);
        // An entry the system made on its own has no person.
        DB::table('action_logs')->insert(['action_type' => 'access revoked', 'item_type' => User::class, 'item_id' => $staff->id,
            'target_type' => User::class, 'target_id' => $staff->id, 'company_id' => $this->property->id, 'created_by' => null,
            'note' => 'Expired automatically', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))
            ->assertSee('Ben Santos '.trans('hams.history.access_revoked'))
            ->assertSeeInOrder([trans('hams.history.system'), trans('hams.history.role_not_recorded'), trans('general.access_revoked')]);
    }

    public function test_each_property_sees_only_its_own_history_and_no_technical_entries()
    {
        $other = Company::factory()->create(['name' => 'Elsewhere Inn']);
        $otherFloor = $this->place(['name' => 'Floor 9', 'hams_type' => 'floor'], $other);
        $otherRoom = $this->place(['name' => 'Room 900', 'hams_type' => 'room', 'hams_room_number' => '900', 'parent_id' => $otherFloor], $other);
        $this->roomEntry(['company_id' => $other->id, 'location_id' => $otherRoom, 'action' => 'Other property renamed']);
        DB::table('action_logs')->insert(['action_type' => 'invited', 'item_type' => User::class, 'item_id' => $this->propertyAdmin->id,
            'target_type' => User::class, 'target_id' => $this->propertyAdmin->id, 'company_id' => null, 'created_by' => $this->propertyAdmin->id,
            'note' => 'No property entry', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hams_property_history')->insert(['company_id' => $this->property->id, 'actor_id' => $this->propertyAdmin->id,
            'actor_name' => 'superadmin', 'role' => 'Super Admin', 'action' => 'Property created', 'new_value' => '{}', 'created_at' => now()]);

        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))
            ->assertOk()
            ->assertSee(trans('hams.history.none_yet'))
            ->assertDontSee('Other property renamed')
            ->assertDontSee('No property entry')
            ->assertDontSee('Property created');
    }

    public function test_filters_naming_another_property_show_nothing_and_are_logged()
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $other = Company::factory()->create();
        $theirFloor = $this->place(['name' => 'Floor 9', 'hams_type' => 'floor'], $other);
        $theirRoom = $this->place(['name' => 'Room 900', 'hams_type' => 'room', 'hams_room_number' => '900', 'parent_id' => $theirFloor], $other);
        $theirAsset = Asset::factory()->create(['company_id' => $other->id, 'location_id' => $theirRoom]);
        $theirStaff = $this->member('Staff', $other);
        $this->roomEntry(['company_id' => $other->id, 'location_id' => $theirRoom, 'actor_id' => $theirStaff->id, 'action' => 'Their change']);
        $this->roomEntry();

        // Our own filters are not logged.
        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index', ['room' => $this->room, 'floor' => $this->floor]))->assertSee('Room renamed');
        $this->assertCount(0, $securityLog->getRecords());

        foreach ([['room' => $theirRoom], ['floor' => $theirFloor], ['asset' => $theirAsset->id], ['person' => $theirStaff->id]] as $filter) {
            $this->get(route('hams.history.index', $filter))->assertOk()
                ->assertSee(trans('hams.history.nothing'))->assertDontSee('Their change')->assertDontSee('Room 900');
        }
        foreach ([[Location::class, $theirRoom], [Location::class, $theirFloor], [Asset::class, $theirAsset->id], [User::class, $theirStaff->id]] as [$model, $id]) {
            $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->context['user_id'] === $this->propertyAdmin->id
                && $record->context['model'] === $model && $record->context['ids'] === [$id]), $model.' '.$id.' was not logged');
        }
    }

    public function test_super_admin_never_reaches_hotel_records_even_through_filters()
    {
        $this->assetEntry(['action' => 'retired']);
        $asset = DB::table('assets')->where('asset_tag', 'HH-0001')->value('id');

        $this->actingAs($this->member('Super Admin'))
            ->get(route('hams.history.index', ['asset' => $asset, 'room' => $this->room, 'action' => 'retired']))
            ->assertOk()->assertSee(trans('hams.history.nothing'))->assertDontSee('HH-0001');
    }

    public function test_super_admin_sees_technical_entries_only_including_ones_without_a_property()
    {
        $superAdmin = $this->member('Super Admin');
        $this->assetEntry(['action' => 'retired']);
        DB::table('hams_property_history')->insert(['company_id' => $this->property->id, 'actor_id' => $superAdmin->id,
            'actor_name' => $superAdmin->username, 'role' => 'Super Admin', 'action' => 'Property Admin invited',
            'new_value' => json_encode(['user_id' => $this->propertyAdmin->id]), 'created_at' => now()]);
        Notification::fake();
        $this->actingAs($superAdmin)->post(route('hams.access.store'), ['first_name' => 'Sam', 'last_name' => 'Lim', 'email' => 'sam@harborhouse.test', 'company_id' => $this->property->id]);
        $noProperty = $this->member('Super Admin', null, ['first_name' => 'Kai', 'last_name' => 'Tan']);
        DB::table('action_logs')->insert(['action_type' => 'invited', 'item_type' => User::class, 'item_id' => $noProperty->id,
            'target_type' => User::class, 'target_id' => $noProperty->id, 'company_id' => null, 'created_by' => $superAdmin->id,
            'hams_role' => 'Super Admin', 'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('hams.history.index'))
            ->assertOk()
            ->assertSee('Property Admin invited')
            ->assertSeeInOrder([trans('hams.history.person'), 'Ana Reyes'])
            ->assertSee('Sam Lim')
            ->assertSee('Kai Tan')
            ->assertDontSee('Retired')
            ->assertDontSee('HH-0001');
    }

    public function test_staff_see_hotel_records_but_not_accounts_and_maintenance_see_no_hotel_records()
    {
        Notification::fake();
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.store'), ['first_name' => 'Mia', 'last_name' => 'Cruz', 'email' => 'mia@harborhouse.test', 'role' => 'staff']);
        $this->roomEntry();

        $this->actingAs($this->member('Staff', $this->property))->get(route('hams.history.index'))
            ->assertOk()->assertSee('Room renamed')->assertDontSee('Mia Cruz');
        $this->actingAs($this->member('Maintenance Personnel', $this->property))->get(route('hams.history.index'))
            ->assertOk()->assertSee(trans('hams.history.maintenance_empty'))->assertDontSee('Room renamed')->assertDontSee('Mia Cruz');

        // Repairs are theirs to see, other asset changes are not.
        $asset = Asset::factory()->create(['company_id' => $this->property->id, 'asset_tag' => 'HH-0009']);
        foreach (['sent_for_repair', 'moved'] as $action) {
            HamsAssetRecordController::record($this->property->id, $asset->id, $action, null, null, null);
        }
        $this->assertSame(['Sent for repair'], $this->get(route('hams.history.index'))->assertOk()->viewData('rows')->pluck('action')->all());
    }

    public function test_filters_narrow_the_list_and_an_empty_result_keeps_the_filters()
    {
        $staff = $this->member('Staff', $this->property, ['first_name' => 'Ben', 'last_name' => 'Santos']);
        $otherRoom = $this->place(['name' => 'Room 102', 'hams_type' => 'room', 'hams_room_number' => '102', 'parent_id' => $this->floor]);
        $this->assetEntry(['created_at' => now()->subDays(10), 'action' => 'registered']);
        $this->roomEntry(['location_id' => $otherRoom, 'actor_id' => $staff->id, 'role' => 'Staff', 'action' => 'Room renamed']);
        $asset = DB::table('assets')->where('asset_tag', 'HH-0001')->value('id');
        $page = fn (array $filters) => $this->actingAs($this->propertyAdmin)->get(route('hams.history.index', $filters));

        // Only the action cells of the list count; the Action filter lists every action too.
        $listed = fn (array $filters) => collect(['Registered', 'Room renamed'])->filter(fn ($action) => str_contains(
            $page($filters)->getContent(), 'data-label="'.trans('hams.history.action').'">'.$action.'<'))->values()->all();

        $this->assertSame(['Room renamed'], $listed(['from' => HamsTime::local(now()->subDay())->toDateString()]));
        $this->assertSame(['Registered'], $listed(['to' => HamsTime::local(now()->subDays(5))->toDateString()]));
        $this->assertSame(['Room renamed'], $listed(['room' => $otherRoom]));
        $this->assertSame(['Registered', 'Room renamed'], $listed(['floor' => $this->floor]));
        $this->assertSame(['Registered'], $listed(['asset' => $asset]));
        $this->assertSame(['Room renamed'], $listed(['person' => $staff->id]));
        $this->assertSame(['Registered'], $listed(['action' => 'registered']));

        $page(['action' => 'registered', 'from' => HamsTime::today()])
            ->assertSee(trans('hams.history.nothing'))
            ->assertSee('value="'.HamsTime::today().'"', false)
            ->assertSee('<option value="registered" selected', false);
    }

    public function test_inspections_show_with_the_inspectors_role_and_each_result_and_follow_the_asset_and_room()
    {
        $inspector = $this->member('Staff', $this->property, ['first_name' => 'Ben', 'last_name' => 'Santos']);
        $asset = Asset::factory()->create(['company_id' => $this->property->id, 'location_id' => $this->room, 'asset_tag' => 'HH-0002']);
        $elsewhere = Asset::factory()->create(['company_id' => $this->property->id, 'asset_tag' => 'HH-0003']);
        $checklist = DB::table('hams_room_checklists')->insertGetId(['company_id' => $this->property->id, 'room_id' => $this->room,
            'opened_by' => $inspector->id, 'opened_by_name' => 'Ben Santos', 'asset_ids' => json_encode([$asset->id]), 'opened_at' => now()->subHour()]);
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $this->property->id, 'room_id' => $this->room,
            'checklist_id' => $checklist, 'inspector_id' => $inspector->id, 'inspector_name' => 'Ben Santos', 'inspector_role' => 'staff', 'submitted_at' => now()]);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $this->property->id, 'asset_id' => $asset->id,
            'result' => 'defective', 'note' => 'Door does not close', 'asset_tag' => 'HH-0002', 'model_name' => 'Minibar 40L',
            'room_number' => '101', 'floor_name' => 'Floor 1', 'created_at' => now()]);
        $page = fn (array $filters = []) => $this->actingAs($this->propertyAdmin)->get(route('hams.history.index', $filters));

        // Opening a checklist changes nothing, so it only shows when it is asked for.
        $rows = fn (array $filters = []) => $page($filters)->assertOk()->viewData('rows')->pluck('action')->unique()->values()->all();
        $this->assertNotContains('Checklist opened', $rows());
        $this->assertSame(['Checklist opened'], $rows(['action' => 'checklist opened']));
        $page()->assertSeeInOrder(['Inspection submitted', 'Room 101'])
            ->assertSeeInOrder(['Ben Santos', 'Staff', 'Inspection submitted'])
            ->assertSeeInOrder(['HH-0002 · Minibar 40L', trans('hams/inspections.results.defective').' — Door does not close']);
        $page(['asset' => $asset->id])->assertSee('Inspection submitted');
        $page(['asset' => $elsewhere->id])->assertSee(trans('hams.history.nothing'));
        $page(['room' => $this->room])->assertSee('Inspection submitted');

        $this->actingAs($this->member('Maintenance Personnel', $this->property))->get(route('hams.history.index'))->assertDontSee('Inspection submitted');
        $this->actingAs($this->member('Super Admin'))->get(route('hams.history.index'))->assertDontSee('Inspection submitted');
    }

    public function test_history_pages_by_twenty_five_newest_first_and_keeps_the_filters_on_the_page_links()
    {
        foreach (range(1, 55) as $minute) {
            $this->roomEntry(['action' => 'Change '.$minute, 'created_at' => now()->subMinutes($minute)]);
        }
        $cell = 'data-label="'.trans('hams.history.action').'">';
        $cells = fn ($response) => substr_count($response->getContent(), $cell);

        $first = $this->actingAs($this->propertyAdmin)->get(route('hams.history.index', ['room' => $this->room]));
        $this->assertSame(25, $cells($first));
        $first->assertSeeInOrder([$cell.'Change 1<', $cell.'Change 2<'], false)->assertDontSee($cell.'Change 26<', false)
            ->assertSee('room='.$this->room.'&amp;page=2', false);

        $second = $this->get(route('hams.history.index', ['room' => $this->room, 'page' => 3]));
        $this->assertSame(5, $cells($second));
        $second->assertSee($cell.'Change 55<', false);
    }

    public function test_asset_and_room_pages_link_to_their_full_history()
    {
        DB::table('companies')->where('id', $this->property->id)->update(['property_code' => 'HHB-01']);
        DB::table('locations')->where('id', $this->room)->update(['hams_room_key' => '101', 'hams_room_type' => 'guest_room']);
        $asset = Asset::factory()->create(['company_id' => $this->property->id, 'location_id' => $this->room]);
        $this->actingAs($this->propertyAdmin);

        $this->get(route('hams.assets.history', $asset))->assertOk() // the asset's History tab (TI2-185)
            ->assertSee('href="'.route('hams.history.index', ['asset' => $asset->id]).'"', false);
        $this->get(route('hams.locations.index'))->assertOk()
            ->assertSee('href="'.route('hams.history.index', ['room' => $this->room]).'"', false);

        // The links must open, so the History page has to be allowed for properties with a code.
        $this->get(route('hams.history.index', ['asset' => $asset->id]))->assertOk();
    }

    public function test_floor_and_room_changes_are_listed_in_history_and_not_on_the_floors_page()
    {
        DB::table('companies')->where('id', $this->property->id)->update(['property_code' => 'HHB-01']);
        DB::table('locations')->where('id', $this->room)->update(['hams_room_key' => '101', 'hams_room_type' => 'guest_room']);
        $this->roomEntry(['action' => 'Room renamed for the test']);
        $history = 'href="'.route('hams.history.index', ['room' => $this->room]).'"';

        foreach (['Property Admin', 'Staff', 'Maintenance Personnel'] as $role) {
            $this->flushSession();
            $this->actingAs($this->member($role, $this->property));
            $page = $this->get(route('hams.locations.index'))->assertOk()->assertDontSee('Recent changes')->assertDontSee('Room renamed for the test');
            if ($role === 'Maintenance Personnel') { // history shows them nothing about rooms, so no link leads there
                $page->assertDontSee($history, false);
            } else {
                $page->assertSee($history, false);
                $this->get(route('hams.history.index', ['room' => $this->room]))->assertOk()->assertSee('Room renamed for the test');
            }
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function writeMethods(): array
    {
        return ['post' => ['post'], 'put' => ['put'], 'patch' => ['patch'], 'delete' => ['delete']];
    }

    #[DataProvider('writeMethods')]
    public function test_history_cannot_be_changed_through_a_direct_request(string $method)
    {
        $entry = $this->assetEntry();

        $this->actingAs($this->propertyAdmin)->{$method}(route('hams.history.index'), ['id' => $entry, 'action' => 'changed'])
            ->assertStatus(405);
        $this->assertSame('moved', DB::table('hams_asset_history')->where('id', $entry)->value('action'));
    }

    public function test_the_history_page_offers_no_way_to_change_or_remove_an_entry()
    {
        $this->assetEntry();

        $html = $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))->assertOk()->getContent();

        // Only the page's own forms count; the account menu's Sign out form belongs to the shell.
        $main = strtolower(\Illuminate\Support\Str::between($html, '<main', '</main>'));
        $this->assertSame(1, substr_count($main, '<form'));
        $this->assertStringContainsString('<form method="GET" action="'.route('hams.history.index').'">', $html);
        $this->assertStringNotContainsString('name="_method"', $html);
        $this->assertStringNotContainsString('contenteditable', $html);
    }

    public function test_what_an_entry_records_cannot_be_changed_and_the_attempt_is_recorded_but_a_user_merge_still_moves_it()
    {
        $entry = $this->hamsAccountEntry();
        $this->actingAs($this->propertyAdmin);

        foreach (['note' => 'rewritten', 'action_type' => 'checkout', 'hams_role' => 'Staff', 'created_by' => $this->propertyAdmin->id + 1000, 'created_at' => '2020-01-01 00:00:00', 'log_meta' => '{}', 'company_id' => 999] as $column => $value) {
            $log = Actionlog::find($entry);
            $log->{$column} = $value;
            try {
                $log->save();
                $this->fail("$column was changed");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        $this->assertDatabaseHas('action_logs', ['id' => $entry, 'note' => 'Invited by email', 'action_type' => 'invited', 'hams_role' => 'Property Admin']);
        $this->assertSame(7, Actionlog::where('action_type', 'change refused')->where('note', "change history entry #$entry")->count());

        $log = Actionlog::find($entry);
        $log->target_id = 12345;
        $log->save();
        $this->assertDatabaseHas('action_logs', ['id' => $entry, 'target_id' => 12345]);
    }

    public function test_the_database_refuses_changing_what_an_entry_records_but_lets_a_user_merge_move_it()
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The database triggers are MySQL only.');
        }
        $entry = $this->hamsAccountEntry();

        foreach (['note' => 'rewritten', 'action_type' => 'checkout', 'hams_role' => 'Staff', 'created_by' => null, 'company_id' => null, 'log_meta' => '{}'] as $column => $value) {
            try {
                DB::table('action_logs')->where('id', $entry)->update([$column => $value]);
                $this->fail("$column was changed");
            } catch (QueryException $e) {
                $this->assertStringContainsString('History cannot be changed', $e->getMessage());
            }
        }

        DB::table('action_logs')->where('id', $entry)->update(['item_id' => 777, 'target_id' => 888,
            'log_meta' => json_encode(['email' => ['old' => null, 'new' => 'a@example.com'], 'companies' => ['old' => [], 'new' => [1]]])]);
        $this->assertDatabaseHas('action_logs', ['id' => $entry, 'item_id' => 777, 'target_id' => 888, 'note' => 'Invited by email']);
    }

    private function hamsAccountEntry(): int
    {
        return DB::table('action_logs')->insertGetId([
            'action_type' => 'invited', 'item_type' => User::class, 'item_id' => $this->propertyAdmin->id, 'created_by' => $this->propertyAdmin->id,
            'hams_role' => 'Property Admin', 'company_id' => $this->property->id, 'note' => 'Invited by email',
            'log_meta' => json_encode(['email' => ['old' => null, 'new' => 'a@example.com']]), 'created_at' => now(),
        ]);
    }

    public function test_only_hams_accounts_with_one_property_can_open_the_history()
    {
        $this->get(route('hams.history.index'))->assertRedirect();
        $this->actingAs(User::factory()->superuser()->create())->get(route('hams.history.index'))->assertForbidden();
        $this->actingAs($this->member('Staff'))->get(route('hams.history.index'))->assertForbidden();
    }
}
