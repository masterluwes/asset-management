<?php

namespace Tests\Feature;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HamsAssetTest extends TestCase
{
    private int $television;

    private int $minibar;

    private int $ready;

    private int $retired;

    protected function setUp(): void
    {
        parent::setUp();
        $this->television = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset'])->id,
        ])->id;
        $this->minibar = AssetModel::factory()->create([
            'category_id' => Category::factory()->create(['name' => 'Minibar', 'category_type' => 'asset'])->id,
        ])->id;
        $this->ready = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->retired = Statuslabel::factory()->archived()->create(['name' => 'Retired'])->id;
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'created_at' => now()]);
    }

    private function member(int $property, string $role = 'Property Admin'): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    private function floor(int $property, string $name, int $order): int
    {
        return DB::table('locations')->insertGetId(['name' => $name, 'company_id' => $property, 'hams_type' => 'floor', 'hams_sort_order' => $order]);
    }

    private function room(int $property, int $floor, string $number): int
    {
        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => $number, 'hams_room_key' => $number, 'hams_room_type' => 'guest_room']);
    }

    private function asset(int $property, ?int $room, string $tag, array $extra = []): void
    {
        DB::table('assets')->insert($extra + ['asset_tag' => $tag, 'company_id' => $property, 'location_id' => $room,
            'model_id' => $this->television, 'status_id' => $this->ready, 'created_at' => now()]);
    }

    private function tags(string $query = ''): array
    {
        $html = $this->get('/asset-registry'.$query)->assertOk()->getContent();
        preg_match_all('/data-label="Tag">\s*([^<\s]+)/', $html, $matches);

        return $matches[1];
    }

    public function test_page_renders()
    {
        $property = $this->property('MNL-01');
        foreach (['Property Admin', 'Staff', 'Maintenance Personnel'] as $role) {
            $this->member($property, $role);
            $this->get('/asset-registry')->assertOk()->assertSee('Asset registry')->assertSee('Hotel MNL-01');
        }
    }

    public function test_requires_permission()
    {
        $property = $this->property('MNL-01');
        $this->actingAs(User::factory()->superuser()->create());
        $this->get('/asset-registry')->assertForbidden();
        $this->member($property, 'Unrelated group');
        $this->get('/asset-registry')->assertForbidden();
    }

    public function test_filters_work_alone_and_combined_and_keep_natural_order()
    {
        $property = $this->property('MNL-01');
        $first = $this->floor($property, '1', 1);
        $second = $this->floor($property, '2', 2);
        $room101 = $this->room($property, $first, '101');
        $room201 = $this->room($property, $second, '201');
        $room1001 = $this->room($property, $second, '1001');
        $this->asset($property, $room1001, 'MNL-0003');
        $this->asset($property, $room201, 'MNL-0010', ['model_id' => $this->minibar, 'hams_old_label' => 'OLD 77']);
        $this->asset($property, $room101, 'MNL-0002', ['serial' => 'SN-ABC']);
        $this->asset($property, $room101, 'MNL-0099', ['status_id' => $this->retired]);
        $this->asset($property, null, 'MNL-0100');
        $this->member($property, 'Staff');

        $this->assertSame(['MNL-0002', 'MNL-0010', 'MNL-0003', 'MNL-0100'], $this->tags());
        $this->get('/asset-registry')->assertSee('4 assets');
        $this->assertSame(['MNL-0002'], $this->tags('?floor='.$first));
        $this->assertSame(['MNL-0010'], $this->tags('?room='.$room201));
        $this->assertSame(['MNL-0002', 'MNL-0003', 'MNL-0100'], $this->tags('?type='.DB::table('models')->where('id', $this->television)->value('category_id')));
        $this->assertSame(['MNL-0099'], $this->tags('?status='.$this->retired));
        $this->assertSame(['MNL-0010'], $this->tags('?q='.urlencode(' 0 01 0 ')));
        $this->assertSame(['MNL-0002'], $this->tags('?q=sn-abc'));
        $this->assertSame(['MNL-0010'], $this->tags('?q=old77'));
        $this->assertSame(['MNL-0003'], $this->tags('?floor='.$second.'&type='.DB::table('models')->where('id', $this->television)->value('category_id')));
        $this->get('/asset-registry?q=zzz')->assertOk()->assertSee('No assets found')->assertSee('Clear filters');
        $this->get('/asset-registry?floor=abc&room=%27%20OR%201=1')->assertOk()->assertSee('4 assets');
    }

    public function test_other_properties_are_never_shown_or_confirmed()
    {
        $mine = $this->property('MNL-01');
        $theirs = $this->property('CEB-01');
        $myRoom = $this->room($mine, $this->floor($mine, 'Ground', 0), '101');
        $theirFloor = $this->floor($theirs, 'Secret floor', 0);
        $theirRoom = $this->room($theirs, $theirFloor, '777');
        $this->asset($mine, $myRoom, 'MNL-0001');
        $this->asset($theirs, $theirRoom, 'CEB-0001');
        $this->member($mine);

        $this->get('/asset-registry')->assertSee('MNL-0001')->assertDontSee('CEB-0001')
            ->assertDontSee('Secret floor')->assertDontSee('777');
        foreach (['?floor='.$theirFloor, '?room='.$theirRoom, '?q=CEB', '?room=999999'] as $query) {
            $this->get('/asset-registry'.$query)->assertOk()->assertSee('No assets found')->assertDontSee('CEB-0001');
        }
    }

    public function test_two_thousand_assets_across_two_properties()
    {
        foreach (['MNL-01', 'CEB-01'] as $code) {
            $property = $this->property($code);
            $rooms = [];
            $floor = $this->floor($property, '1', 1);
            foreach (range(101, 140) as $number) {
                $rooms[] = $this->room($property, $floor, (string) $number);
            }
            foreach (array_chunk(range(1, 1000), 250) as $chunk) {
                DB::table('assets')->insert(array_map(fn ($n) => [
                    'asset_tag' => $code.'-'.str_pad($n, 5, '0', STR_PAD_LEFT), 'company_id' => $property,
                    'location_id' => $rooms[$n % 40], 'model_id' => $n % 3 ? $this->television : $this->minibar,
                    'status_id' => $n % 20 ? $this->ready : $this->retired, 'created_at' => now(),
                ], $chunk));
            }
        }
        $this->member($property);

        $this->get('/asset-registry')->assertOk()->assertSee('950 assets')->assertDontSee('MNL-01-');
        // Tags 00900 to 00999 contain "-009"; 5 of those 100 are retired.
        $response = $this->get('/asset-registry?q=ceb-01-009&floor='.$floor)->assertOk()->assertSee('95 assets');
        $this->assertStringContainsString('floor='.$floor, $response->viewData('assets')->nextPageUrl());
        $this->assertSame(['CEB-01-00001', 'CEB-01-00041', 'CEB-01-00081'], array_slice($this->tags(), 0, 3));
    }
}
