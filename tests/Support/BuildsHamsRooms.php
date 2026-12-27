<?php

namespace Tests\Support;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A HAMS property with one floor, and helpers to add rooms, assets and members, for room inspection tests.
 */
trait BuildsHamsRooms
{
    private int $television;

    private int $minibar;

    private int $ready;

    private int $retired;

    private int $property;

    private int $floor;

    /** Fake checklist ids for inspected(); a counter, so they never collide. */
    private int $nextChecklistId = 1_000_000;

    private function setUpHamsRooms(): void
    {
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

    /** A room with one asset in it, so there is something to inspect and it can be due. */
    private function furnishedRoom(string $number, array $extra = [], ?int $property = null, ?int $floor = null): int
    {
        $room = $this->room($number, $extra, $property, $floor);
        $this->asset($room, 'TAG-'.$room, ['company_id' => $property ?? $this->property]);

        return $room;
    }

    private function inspected(int $room, string $when): void
    {
        DB::table('hams_inspections')->insert(['company_id' => $this->property, 'room_id' => $room, 'checklist_id' => ++$this->nextChecklistId,
            'inspector_id' => 1, 'inspector_name' => 'Someone', 'inspector_role' => 'staff', 'submitted_at' => $when]);
    }

    private function open(int $room): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('hams.inspections.open', $room));
    }
}
