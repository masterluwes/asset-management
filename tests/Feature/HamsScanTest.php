<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The top bar's search, QR scanners, and labels for a label printer. */
class HamsScanTest extends TestCase
{
    private int $property;

    private int $asset;

    private int $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->property = $this->property('HBR');
        $this->room = $this->room('309');
        $this->asset = $this->asset('HBR-HK-SOFA-0001', $this->room);
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'property_active' => 1, 'created_at' => now()]);
    }

    private function room(string $number): int
    {
        $floor = DB::table('locations')->insertGetId(['name' => 'Floor of '.$number, 'company_id' => $this->property, 'hams_type' => 'floor']);

        return DB::table('locations')->insertGetId(['name' => $number, 'company_id' => $this->property, 'parent_id' => $floor, 'hams_type' => 'room', 'hams_room_number' => $number, 'hams_room_key' => $number]);
    }

    private function asset(string $tag, ?int $room = null): int
    {
        $category = DB::table('categories')->insertGetId(['name' => 'Sofa', 'category_type' => 'asset', 'created_at' => now()]);

        return DB::table('assets')->insertGetId(['asset_tag' => $tag, 'serial' => 'SN-77', 'company_id' => $this->property, 'location_id' => $room, 'created_at' => now(),
            'model_id' => DB::table('models')->insertGetId(['name' => 'Sofa model', 'category_id' => $category, 'created_at' => now()]),
            'status_id' => Statuslabel::factory()->readyToDeploy()->create()->id]);
    }

    private function member(string $role, ?int $property = null): void
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $role], ['permissions' => '{}']));
        $user->companies()->attach($property ?? $this->property);
        $this->flushSession();
        $this->actingAs($user);
    }

    public function test_a_scanned_label_tag_or_serial_opens_its_asset_and_a_room_number_its_room(): void
    {
        foreach (['Property Admin', 'Staff'] as $role) {
            $this->member($role);
            foreach ([route('hardware.show', $this->asset), 'HBR-HK-SOFA-0001', 'SN-77'] as $scan) {
                $this->get(route('hams.assets.find', ['q' => $scan]))->assertRedirect(route('hams.assets.show', $this->asset));
            }
            $this->get(route('hams.assets.find', ['q' => 'room 309']))->assertRedirect(route('hams.locations.rooms.show', $this->room));
        }
        $this->getJson(route('hams.assets.find', ['q' => 'sofa']))->assertOk()->assertJsonPath('assets.0.detail', 'Room 309 · HBR-HK-SOFA-0001');
        $this->getJson(route('hams.assets.find', ['q' => '30']))->assertJsonPath('rooms.0.label', 'Room 309');
    }

    public function test_another_property_finds_nothing_of_this_one(): void
    {
        $this->member('Property Admin', $this->property('MNL'));
        foreach ([route('hardware.show', $this->asset), 'HBR-HK-SOFA-0001', '309', '%'] as $search) {
            $this->getJson(route('hams.assets.find', ['q' => $search]))->assertExactJson(['rooms' => [], 'assets' => []]);
        }
        $this->get(route('hams.assets.find', ['q' => route('hardware.show', $this->asset)]))->assertRedirect()->assertDontSee('SOFA-0001');
        $this->getJson(route('hams.assets.find', ['q' => ['x']]))->assertOk();
    }

    public function test_labels_follow_the_label_size_the_property_admin_chose(): void
    {
        $this->member('Property Admin');
        $print = route('hams.assets.labels.print', ['ids' => [$this->asset]]);
        $this->get($print)->assertSee('size: A4', false);

        $this->patch(route('hams.assets.labels.size'), ['size' => '50x30'])->assertSessionHasNoErrors();
        $this->get($print)->assertSee(['size: 50mm 30mm', 'HBR-HK-SOFA-0001', 'choose your label printer'], false);
        $this->patch(route('hams.assets.labels.size'), ['size' => 'other', 'width' => 45, 'height' => 45])->assertSessionHasNoErrors();
        $this->get(route('hams.assets.labels.print', ['test' => 1]))->assertSee(['size: 45mm 45mm', 'Test label'], false);
        $this->get(route('hams.assets.labels'))->assertSee('45 × 45 mm');

        $this->patch(route('hams.assets.labels.size'), ['size' => 'other', 'width' => 500])->assertSessionHasErrors(['width', 'height']);
        $this->patch(route('hams.assets.labels.size'), ['size' => '1x1;}'])->assertSessionHasErrors('size');
        $this->member('Staff');
        $this->patch(route('hams.assets.labels.size'), ['size' => 'a4'])->assertForbidden();
        $this->assertDatabaseHas('companies', ['id' => $this->property, 'hams_label_size' => '45x45']);
    }
}
