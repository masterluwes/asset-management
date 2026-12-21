<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Starter shared model list of common hotel assets (TI2-26): one asset category, maker and model per item.
 * Safe to run again: existing categories, makers and models are matched by name and never duplicated.
 * Run with: php artisan db:seed --class=HamsModelSeeder
 */
class HamsModelSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: string}> category => [maker, model] */
    private const MODELS = [
        'Air conditioner' => ['Daikin', 'Daikin 1.5HP Split AC'],
        'Bathroom scale' => ['Salter', 'Salter Digital Scale'],
        'Bedside lamp' => ['Generic', 'Twin Arm Bedside Lamp'],
        'Coffee machine' => ['Nespresso', 'Nespresso Essenza Mini'],
        'Commercial oven' => ['Rational', 'Rational Combi Oven'],
        'Curtain motor' => ['Somfy', 'Somfy Glydea Motor'],
        'Desk lamp' => ['Generic', 'Hospitality Desk Lamp'],
        'Dishwasher' => ['Hobart', 'Hobart Hood Dishwasher'],
        'Door lock' => ['Assa Abloy', 'Assa Abloy RFID Lock'],
        'Electric kettle' => ['Philips', 'Philips 1L Kettle'],
        'Floor lamp' => ['Generic', 'Arc Floor Lamp'],
        'Hair dryer' => ['Valera', 'Valera Wall Hair Dryer'],
        'Ice machine' => ['Hoshizaki', 'Hoshizaki Ice Maker'],
        'In-room safe' => ['Onity', 'Onity Digital Safe'],
        'Iron' => ['Philips', 'Philips Steam Iron'],
        'Minibar' => ['Dometic', 'Dometic 40L Minibar'],
        'Pool pump' => ['Pentair', 'Pentair Pool Pump'],
        'Refrigerator' => ['True', 'True Reach-in Refrigerator'],
        'Smoke detector' => ['Hochiki', 'Hochiki Smoke Detector'],
        'Sound system' => ['Bose', 'Bose Commercial Speaker Set'],
        'Telephone' => ['Teledex', 'Teledex Guest Phone'],
        'Television' => ['Samsung', 'Samsung 43in Hotel TV'],
        'Tumble dryer' => ['Electrolux', 'Electrolux 20kg Dryer'],
        'Washing machine' => ['Electrolux', 'Electrolux 20kg Washer'],
    ];

    /** Short code of each starter asset type for asset tags (TI2-180). */
    public const CODES = [
        'Air conditioner' => 'AC', 'Bathroom scale' => 'SCL', 'Bedside lamp' => 'BLMP', 'Coffee machine' => 'COF',
        'Commercial oven' => 'OVN', 'Curtain motor' => 'CRT', 'Desk lamp' => 'DLMP', 'Dishwasher' => 'DW',
        'Door lock' => 'LOCK', 'Electric kettle' => 'KTL', 'Floor lamp' => 'FLMP', 'Hair dryer' => 'HD',
        'Ice machine' => 'ICE', 'In-room safe' => 'SAFE', 'Iron' => 'IRON', 'Minibar' => 'MB',
        'Pool pump' => 'PMP', 'Refrigerator' => 'FRG', 'Smoke detector' => 'SMK', 'Sound system' => 'SND',
        'Telephone' => 'TEL', 'Television' => 'TV', 'Tumble dryer' => 'TD', 'Washing machine' => 'WM',
    ];

    public function run(): void
    {
        $now = now();
        foreach (self::MODELS as $category => [$maker, $model]) {
            $categoryId = DB::table('categories')->where('name', $category)->where('category_type', 'asset')->whereNull('deleted_at')->value('id')
                ?? DB::table('categories')->insertGetId(['name' => $category, 'category_type' => 'asset', 'created_at' => $now, 'updated_at' => $now]);
            // A code the Super Admin already set, or one another type uses, is never overwritten.
            if (! DB::table('categories')->where('hams_code', self::CODES[$category])->exists()) {
                DB::table('categories')->where('id', $categoryId)->whereNull('hams_code')->update(['hams_code' => self::CODES[$category]]);
            }
            $makerId = DB::table('manufacturers')->where('name', $maker)->whereNull('deleted_at')->value('id')
                ?? DB::table('manufacturers')->insertGetId(['name' => $maker, 'created_at' => $now, 'updated_at' => $now]);
            $existing = DB::table('models')->where('name', $model)->whereNull('deleted_at')->first(['id', 'manufacturer_id']);
            if (! $existing) {
                DB::table('models')->insert(['name' => $model, 'category_id' => $categoryId, 'manufacturer_id' => $makerId,
                    'created_at' => $now, 'updated_at' => $now]);
            } elseif (! $existing->manufacturer_id) {
                DB::table('models')->where('id', $existing->id)->update(['manufacturer_id' => $makerId, 'updated_at' => $now]);
            }
        }
    }
}
