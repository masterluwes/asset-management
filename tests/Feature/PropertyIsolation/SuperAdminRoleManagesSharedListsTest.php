<?php

namespace Tests\Feature\PropertyIsolation;

use App\Models\Category;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Tests\TestCase;

/**
 * The HAMS Super Admin is a permission group, not a Snipe-IT superuser, so the shared-list rule
 * must let the role through itself under property isolation.
 */
class SuperAdminRoleManagesSharedListsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->settings->enableMultipleFullCompanySupport();
    }

    private function member(string $group, ?Company $company = null): User
    {
        $user = ($company ? User::factory()->forCompany($company) : User::factory()->withoutCompany())->create();
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    public function test_super_admin_role_can_create_a_category()
    {
        $this->actingAsForApi($this->member('Super Admin'))
            ->postJson(route('api.categories.store'), ['name' => 'Beds', 'category_type' => 'asset'])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertDatabaseHas('categories', ['name' => 'Beds']);
    }

    public function test_property_admin_cannot_create_a_category()
    {
        $this->actingAsForApi($this->member('Property Admin', Company::factory()->create()))
            ->postJson(route('api.categories.store'), ['name' => 'Beds', 'category_type' => 'asset'])
            ->assertForbidden();

        $this->assertFalse(Category::where('name', 'Beds')->exists());
    }
}
