<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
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
            ->assertSeeInOrder(['Room renamed', 'Room 101', 'Moved', 'HH-0001 · Minibar'])
            ->assertSee('Ana Reyes')
            ->assertSee('Property Admin')
            ->assertSee(now()->format('M j, Y'))
            ->assertSee(trans('hams.history.times_in', ['zone' => now()->format('T')]));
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
            ->assertSee(trans('hams.history.nothing'))
            ->assertDontSee('Other property renamed')
            ->assertDontSee('No property entry')
            ->assertDontSee('Property created');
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
            ->assertOk()->assertSee(trans('hams.history.nothing'))->assertDontSee('Room renamed')->assertDontSee('Mia Cruz');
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

        $this->assertSame(['Room renamed'], $listed(['from' => now()->subDay()->toDateString()]));
        $this->assertSame(['Registered'], $listed(['to' => now()->subDays(5)->toDateString()]));
        $this->assertSame(['Room renamed'], $listed(['room' => $otherRoom]));
        $this->assertSame(['Registered', 'Room renamed'], $listed(['floor' => $this->floor]));
        $this->assertSame(['Registered'], $listed(['asset' => $asset]));
        $this->assertSame(['Room renamed'], $listed(['person' => $staff->id]));
        $this->assertSame(['Registered'], $listed(['action' => 'registered']));

        $page(['action' => 'registered', 'from' => now()->toDateString()])
            ->assertSee(trans('hams.history.nothing'))
            ->assertSee('value="'.now()->toDateString().'"', false)
            ->assertSee('<option value="registered" selected', false);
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

    public function test_only_hams_accounts_with_one_property_can_open_the_history()
    {
        $this->get(route('hams.history.index'))->assertRedirect();
        $this->actingAs(User::factory()->superuser()->create())->get(route('hams.history.index'))->assertForbidden();
        $this->actingAs($this->member('Staff'))->get(route('hams.history.index'))->assertForbidden();
    }
}
