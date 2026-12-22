<?php

namespace Database\Seeders;

use App\Models\CustomField;
use App\Models\CustomFieldset;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * TI2-181: spec fields for starter asset types, as Snipe-IT custom fields. Each type's fieldset goes on its models that
 * have none yet, so the asset form shows them. Safe to run again: existing fields, fieldsets and model choices are kept.
 * Run after HamsModelSeeder: php artisan db:seed --class=HamsSpecFieldSeeder --force
 */
class HamsSpecFieldSeeder extends Seeder
{
    /** Asset type => its spec fields: name => [Snipe-IT format, element, list options]. */
    public const SPECS = [
        'Air conditioner' => ['Horsepower' => ['NUMERIC', 'text', null], 'Refrigerant' => ['ANY', 'listbox', "R32\nR410A\nR22"]],
        'Television' => ['Screen size (inches)' => ['NUMERIC', 'text', null], 'IP address' => ['IP', 'text', null]],
        'Minibar' => ['Capacity (litres)' => ['NUMERIC', 'text', null]],
        'Refrigerator' => ['Capacity (litres)' => ['NUMERIC', 'text', null]],
    ];

    public function run(): void
    {
        foreach (self::SPECS as $type => $fields) {
            $category = DB::table('categories')->where('name', $type)->where('category_type', 'asset')->whereNull('deleted_at')->value('id');
            if (! $category) {
                continue;
            }
            $fieldset = CustomFieldset::firstOrCreate(['name' => $type.' specs']);
            $order = 0;
            foreach ($fields as $name => [$format, $element, $options]) {
                // Through the model: creating a custom field adds its column to the assets table.
                $field = CustomField::firstOrCreate(['name' => $name], ['format' => $format, 'element' => $element, 'field_values' => $options]);
                $fieldset->fields()->syncWithoutDetaching([$field->id => ['required' => 0, 'order' => ++$order]]);
            }
            DB::table('models')->where('category_id', $category)->whereNull('fieldset_id')->whereNull('deleted_at')
                ->update(['fieldset_id' => $fieldset->id, 'updated_at' => now()]);
        }
    }
}
