<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Tests\TestCase;

class HamsActionlogRoleTest extends TestCase
{
    private function member(string $group, ?Company $company = null): User
    {
        $user = ($company ? User::factory()->forCompany($company) : User::factory()->withoutCompany())->create();
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    /**
     * The way Snipe-IT writes its own entries: the signed-in person, or nobody.
     */
    private function logEdit(Asset $asset): Actionlog
    {
        $log = new Actionlog;
        $log->item_type = Asset::class;
        $log->item_id = $asset->id;
        $log->created_by = auth()->id();
        $log->logaction(ActionType::Update);

        return $log->fresh();
    }

    public function test_every_entry_keeps_the_role_and_property_of_the_moment()
    {
        $property = Company::factory()->create();
        $admin = $this->member('Property Admin', $property);
        $asset = Asset::factory()->create(['company_id' => $property->id]);

        $this->actingAs($admin);
        $log = $this->logEdit($asset);
        $this->assertSame('Property Admin', $log->hams_role);
        $this->assertSame($property->id, (int) $log->company_id);

        // A later role change leaves the old entry as it was.
        $admin->groups()->sync([Group::firstOrCreate(['name' => 'Staff'], ['permissions' => '{}'])->id]);
        $this->logEdit($asset);
        $this->assertSame('Property Admin', $log->fresh()->hams_role);
        $this->assertSame('Staff', Actionlog::latest('id')->first()->hams_role);
    }

    public function test_an_entry_nobody_made_is_saved_as_system()
    {
        $asset = Asset::factory()->create();

        $log = $this->logEdit($asset);

        $this->assertNull($log->created_by);
        $this->assertSame(trans('hams.history.system'), $log->hams_role);
    }

    public function test_the_break_glass_account_is_saved_as_superuser_and_a_given_role_is_kept()
    {
        $this->actingAs(User::factory()->superuser()->create());
        $this->assertSame(trans('hams.history.superuser'), $this->logEdit(Asset::factory()->create())->hams_role);

        $log = new Actionlog(['item_type' => Asset::class, 'item_id' => Asset::factory()->create()->id]);
        $log->hams_role = 'Property Admin';
        $log->logaction(ActionType::Update);
        $this->assertSame('Property Admin', $log->fresh()->hams_role);
    }
}
