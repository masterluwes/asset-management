<?php

namespace Tests\Feature\PropertyIsolation;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TI2-69: asset models, categories, manufacturers and status labels are shared by every property,
 * so a property user may pick them but only the Super Admin may change them.
 */
class SharedListsAreSuperAdminOnlyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->settings->enableMultipleFullCompanySupport();
    }

    /**
     * @return array<string, array{0: string, 1: class-string, 2: \Closure(): array<string, mixed>}>
     */
    public static function sharedLists(): array
    {
        return [
            'categories' => ['categories', Category::class, fn () => ['name' => 'Beds', 'category_type' => 'asset']],
            'manufacturers' => ['manufacturers', Manufacturer::class, fn () => ['name' => 'Acme']],
            'models' => ['models', AssetModel::class, fn () => ['name' => 'Queen Bed', 'category_id' => Category::factory()->forAssets()->create()->id]],
            'status labels' => ['statuslabels', Statuslabel::class, fn () => ['name' => 'Working', 'type' => 'deployable']],
        ];
    }

    #[DataProvider('sharedLists')]
    public function test_property_admin_cannot_create_edit_or_delete_a_shared_list_item(string $route, string $modelClass, \Closure $payload): void
    {
        $propertyAdmin = User::factory()->admin()->create();
        $item = $modelClass::factory()->create();

        $this->actingAsForApi($propertyAdmin)->postJson(route("api.$route.store"), $payload())->assertForbidden();
        $this->actingAsForApi($propertyAdmin)->patchJson(route("api.$route.update", $item), ['name' => 'Changed'])->assertForbidden();
        $this->actingAsForApi($propertyAdmin)->deleteJson(route("api.$route.destroy", $item))->assertForbidden();

        $this->assertNotEquals('Changed', $item->fresh()->name);
        $this->assertNull($item->fresh()->deleted_at);
    }

    #[DataProvider('sharedLists')]
    public function test_property_admin_can_still_list_shared_list_items_to_pick_from(string $route): void
    {
        $this->actingAsForApi(User::factory()->admin()->create())
            ->getJson(route("api.$route.index"))
            ->assertOk();
    }

    #[DataProvider('sharedLists')]
    public function test_super_admin_can_create_a_shared_list_item(string $route, string $modelClass, \Closure $payload): void
    {
        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route("api.$route.store"), $payload())
            ->assertOk()
            ->assertStatusMessageIs('success');
    }
}
