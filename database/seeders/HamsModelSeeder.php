<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Starter shared model list of common hotel assets (TI2-26): one asset category, maker and model per item,
 * with the category's tag code (TI2-180) and usual area in a room (TI2-183).
 * Safe to run again: existing categories, makers and models are matched by name and never duplicated,
 * and a code or area that is already set is kept.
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
        // Room fixtures and furniture (TI2-183): the hotel's own make is added as a model when it is known.
        'Bathroom sink' => ['Generic', 'Generic Bathroom sink'],
        'Bathtub' => ['Generic', 'Generic Bathtub'],
        'Bed' => ['Generic', 'Generic Bed'],
        'Bedside table' => ['Generic', 'Generic Bedside table'],
        'Bidet' => ['Generic', 'Generic Bidet'],
        'Cable box' => ['Generic', 'Generic Cable box'],
        'Ceiling light' => ['Generic', 'Generic Ceiling light'],
        'Chair' => ['Generic', 'Generic Chair'],
        'Coffee table' => ['Generic', 'Generic Coffee table'],
        'Curtain' => ['Generic', 'Generic Curtain'],
        'Desk' => ['Generic', 'Generic Desk'],
        'Dining table' => ['Generic', 'Generic Dining table'],
        'Doorbell' => ['Generic', 'Generic Doorbell'],
        'Emergency light' => ['Generic', 'Generic Emergency light'],
        'Exhaust fan' => ['Generic', 'Generic Exhaust fan'],
        'Key card switch' => ['Generic', 'Generic Key card switch'],
        'Kitchen cabinet' => ['Generic', 'Generic Kitchen cabinet'],
        'Kitchen sink' => ['Generic', 'Generic Kitchen sink'],
        'Microwave' => ['Generic', 'Generic Microwave'],
        'Mirror' => ['Generic', 'Generic Mirror'],
        'Range hood' => ['Generic', 'Generic Range hood'],
        'Shower' => ['Generic', 'Generic Shower'],
        'Sofa' => ['Generic', 'Generic Sofa'],
        'Sprinkler' => ['Generic', 'Generic Sprinkler'],
        'Stove' => ['Generic', 'Generic Stove'],
        'Thermostat' => ['Generic', 'Generic Thermostat'],
        'Toilet' => ['Generic', 'Generic Toilet'],
        'Wardrobe' => ['Generic', 'Generic Wardrobe'],
        'Water heater' => ['Generic', 'Generic Water heater'],
        'Wifi access point' => ['Generic', 'Generic Wifi access point'],
    ];

    /** Short code of each starter asset type for asset tags (TI2-180). */
    public const CODES = [
        'Air conditioner' => 'AC', 'Bathroom scale' => 'SCL', 'Bedside lamp' => 'BLMP', 'Coffee machine' => 'COF',
        'Commercial oven' => 'OVN', 'Curtain motor' => 'CRT', 'Desk lamp' => 'DLMP', 'Dishwasher' => 'DW',
        'Door lock' => 'LOCK', 'Electric kettle' => 'KTL', 'Floor lamp' => 'FLMP', 'Hair dryer' => 'HD',
        'Ice machine' => 'ICE', 'In-room safe' => 'SAFE', 'Iron' => 'IRON', 'Minibar' => 'MB',
        'Pool pump' => 'PMP', 'Refrigerator' => 'FRG', 'Smoke detector' => 'SMK', 'Sound system' => 'SND',
        'Telephone' => 'TEL', 'Television' => 'TV', 'Tumble dryer' => 'TD', 'Washing machine' => 'WM',
        'Bathroom sink' => 'BSNK', 'Bathtub' => 'TUB', 'Bed' => 'BED', 'Bedside table' => 'BTBL',
        'Bidet' => 'BDT', 'Cable box' => 'CBOX', 'Ceiling light' => 'CLT', 'Chair' => 'CHR',
        'Coffee table' => 'CTBL', 'Curtain' => 'CURT', 'Desk' => 'DESK', 'Dining table' => 'DTBL',
        'Doorbell' => 'BELL', 'Emergency light' => 'EML', 'Exhaust fan' => 'EXF', 'Key card switch' => 'KCS',
        'Kitchen cabinet' => 'KCAB', 'Kitchen sink' => 'KSNK', 'Microwave' => 'MWO', 'Mirror' => 'MIR',
        'Range hood' => 'HOOD', 'Shower' => 'SHW', 'Sofa' => 'SOFA', 'Sprinkler' => 'SPR',
        'Stove' => 'STV', 'Thermostat' => 'THM', 'Toilet' => 'WC', 'Wardrobe' => 'WRD',
        'Water heater' => 'WH', 'Wifi access point' => 'WAP',
    ];

    /** The part of a room each asset type is usually in (TI2-183); types of common areas have none. */
    public const AREAS = [
        'Door lock' => 'entrance', 'Smoke detector' => 'entrance', 'Doorbell' => 'entrance', 'Emergency light' => 'entrance',
        'Key card switch' => 'entrance', 'Sprinkler' => 'entrance',
        'Air conditioner' => 'bedroom', 'Television' => 'bedroom', 'Telephone' => 'bedroom', 'In-room safe' => 'bedroom',
        'Minibar' => 'bedroom', 'Bedside lamp' => 'bedroom', 'Desk lamp' => 'bedroom', 'Floor lamp' => 'bedroom',
        'Curtain motor' => 'bedroom', 'Electric kettle' => 'bedroom', 'Coffee machine' => 'bedroom', 'Iron' => 'bedroom',
        'Bed' => 'bedroom', 'Bedside table' => 'bedroom', 'Cable box' => 'bedroom', 'Ceiling light' => 'bedroom',
        'Chair' => 'bedroom', 'Coffee table' => 'bedroom', 'Curtain' => 'bedroom', 'Desk' => 'bedroom',
        'Mirror' => 'bedroom', 'Sofa' => 'bedroom', 'Thermostat' => 'bedroom', 'Wardrobe' => 'bedroom',
        'Wifi access point' => 'bedroom',
        'Hair dryer' => 'bathroom', 'Bathroom scale' => 'bathroom', 'Bathroom sink' => 'bathroom', 'Bathtub' => 'bathroom',
        'Bidet' => 'bathroom', 'Exhaust fan' => 'bathroom', 'Shower' => 'bathroom', 'Toilet' => 'bathroom',
        'Water heater' => 'bathroom',
        'Refrigerator' => 'kitchen', 'Washing machine' => 'kitchen', 'Dining table' => 'kitchen', 'Kitchen cabinet' => 'kitchen',
        'Kitchen sink' => 'kitchen', 'Microwave' => 'kitchen', 'Range hood' => 'kitchen', 'Stove' => 'kitchen',
    ];

    /** The first Refrigerator is a commercial one, so guest rooms get their own size. */
    private const ROOM_REFRIGERATOR = 'Generic Room Refrigerator';

    /** The model of an asset type that the usual room types hold. */
    public static function roomModel(string $category): ?string
    {
        return $category === 'Refrigerator' ? self::ROOM_REFRIGERATOR : self::MODELS[$category][1] ?? null;
    }

    public function run(): void
    {
        $now = now();
        $models = collect(self::MODELS)->map(fn (array $model, string $category) => [$category, ...$model])->values()
            ->push(['Refrigerator', 'Generic', self::ROOM_REFRIGERATOR]);
        foreach ($models as [$category, $maker, $model]) {
            $categoryId = DB::table('categories')->where('name', $category)->where('category_type', 'asset')->whereNull('hams_company_id')->whereNull('deleted_at')->value('id')
                ?? DB::table('categories')->insertGetId(['name' => $category, 'category_type' => 'asset', 'created_at' => $now, 'updated_at' => $now]);
            // A code the Super Admin already set, or one another type uses, is never overwritten.
            if (! DB::table('categories')->where('hams_code', self::CODES[$category])->exists()) {
                DB::table('categories')->where('id', $categoryId)->whereNull('hams_code')->update(['hams_code' => self::CODES[$category]]);
            }
            if (isset(self::AREAS[$category])) {
                DB::table('categories')->where('id', $categoryId)->whereNull('hams_area')->update(['hams_area' => self::AREAS[$category]]);
            }
            $makerId = DB::table('manufacturers')->where('name', $maker)->whereNull('deleted_at')->value('id')
                ?? DB::table('manufacturers')->insertGetId(['name' => $maker, 'created_at' => $now, 'updated_at' => $now]);
            $existing = DB::table('models')->where('name', $model)->whereNull('hams_company_id')->whereNull('deleted_at')->first(['id', 'manufacturer_id']);
            if (! $existing) {
                DB::table('models')->insert(['name' => $model, 'category_id' => $categoryId, 'manufacturer_id' => $makerId,
                    'created_at' => $now, 'updated_at' => $now]);
            } elseif (! $existing->manufacturer_id) {
                DB::table('models')->where('id', $existing->id)->update(['manufacturer_id' => $makerId, 'updated_at' => $now]);
            }
        }
    }
}
