<?php

namespace Tests\Feature\PropertyIsolation;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Import;
use App\Models\User;
use Tests\Feature\Importing\Api\ImportDataTestCase;
use Tests\Support\Importing\AssetsImportFileBuilder;
use Tests\Support\Importing\CategoriesImportFileBuilder;
use Tests\Support\Importing\CleansUpImportFiles;

class ImporterCannotCreateSharedListsTest extends ImportDataTestCase
{
    use CleansUpImportFiles;

    public function test_a_property_admin_cannot_run_a_category_import(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $propertyAdmin = User::factory()->admin()->canImport()->create();
        $builder = CategoriesImportFileBuilder::new();
        $import = Import::factory()->categories()->create([
            'file_path' => $builder->saveToImportsDirectory(),
            'created_by' => $propertyAdmin->id,
        ]);

        $this->actingAsForApi($propertyAdmin)
            ->importFileResponse(['import' => $import->id, 'import-type' => 'category'])
            ->assertForbidden();

        $this->assertDatabaseMissing('categories', ['name' => $builder->firstRow()['name']]);
    }

    public function test_an_asset_import_by_a_property_admin_cannot_create_a_new_category_or_model(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $property = Company::factory()->create();
        $propertyAdmin = $property->users()->save(User::factory()->admin()->canImport()->make());
        $builder = AssetsImportFileBuilder::new(['companyName' => $property->name]);
        $import = Import::factory()->asset()->create([
            'file_path' => $builder->saveToImportsDirectory(),
            'created_by' => $propertyAdmin->id,
        ]);

        $this->actingAsForApi($propertyAdmin)
            ->importFileResponse(['import' => $import->id, 'import-type' => 'asset']);

        $row = $builder->firstRow();
        $this->assertFalse(Category::where('name', $row['category'])->exists());
        $this->assertFalse(AssetModel::where('name', $row['model'])->exists());
        $this->assertFalse(Asset::where('serial', $row['serialNumber'])->exists());
    }

    public function test_the_super_admin_can_still_import_new_categories_and_models(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $superAdmin = User::factory()->superuser()->create();
        $builder = AssetsImportFileBuilder::new();
        $import = Import::factory()->asset()->create([
            'file_path' => $builder->saveToImportsDirectory(),
            'created_by' => $superAdmin->id,
        ]);

        $this->actingAsForApi($superAdmin)
            ->importFileResponse(['import' => $import->id, 'import-type' => 'asset'])
            ->assertOk();

        $this->assertTrue(Category::where('name', $builder->firstRow()['category'])->exists());
    }
}
