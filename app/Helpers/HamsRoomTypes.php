<?php

namespace App\Helpers;

use Database\Seeders\HamsModelSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The areas of a room and what the usual room types hold (TI2-183). A property gets its own copy of these contents and
 * changes it freely; nothing here is read again after that.
 */
class HamsRoomTypes
{
    public const AREAS = ['entrance', 'bedroom', 'bathroom', 'kitchen'];

    /** Asset type => how many. "With kitchen" adds this list to a room type. */
    private const KITCHEN = [
        'Refrigerator' => 1, 'Microwave' => 1, 'Stove' => 1, 'Range hood' => 1, 'Kitchen sink' => 1, 'Kitchen cabinet' => 1, 'Dining table' => 1,
    ];

    private const STANDARD = [
        'Door lock' => 1, 'Key card switch' => 1, 'Smoke detector' => 1, 'Sprinkler' => 1,
        'Air conditioner' => 1, 'Television' => 1, 'Cable box' => 1, 'Wifi access point' => 1, 'Telephone' => 1, 'In-room safe' => 1,
        'Minibar' => 1, 'Ceiling light' => 1, 'Curtain' => 1, 'Bed' => 1, 'Bedside lamp' => 2, 'Bedside table' => 2, 'Wardrobe' => 1,
        'Desk' => 1, 'Chair' => 1, 'Mirror' => 1, 'Electric kettle' => 1,
        'Water heater' => 1, 'Toilet' => 1, 'Bidet' => 1, 'Bathroom sink' => 1, 'Shower' => 1, 'Exhaust fan' => 1, 'Hair dryer' => 1,
    ];

    private const EXECUTIVE = [...self::STANDARD, 'Coffee machine' => 1, 'Sofa' => 1, 'Coffee table' => 1, 'Floor lamp' => 1, 'Bathtub' => 1];

    /** The second television and air conditioner are for the living area. */
    private const ONE_BEDROOM = [...self::EXECUTIVE, ...self::KITCHEN, 'Television' => 2, 'Air conditioner' => 2];

    /** A second set for the other bedroom and bathroom. */
    private const TWO_BEDROOM = [...self::ONE_BEDROOM, 'Television' => 3, 'Air conditioner' => 3, 'Ceiling light' => 2, 'Curtain' => 2, 'Bed' => 2,
        'Bedside lamp' => 4, 'Bedside table' => 4, 'Wardrobe' => 2, 'Mirror' => 2, 'Water heater' => 2, 'Toilet' => 2, 'Bidet' => 2,
        'Bathroom sink' => 2, 'Shower' => 2, 'Exhaust fan' => 2, 'Hair dryer' => 2];

    /** The usual room types, offered to a property with none yet. */
    public const USUAL = ['Standard' => self::STANDARD, 'Executive' => self::EXECUTIVE, '1-bedroom' => self::ONE_BEDROOM, '2-bedroom' => self::TWO_BEDROOM];

    /**
     * The usual contents of each usual room type by its name: rows with model_id (the shared list's model for the asset
     * type), type, quantity and area.
     */
    public static function usual(): Collection
    {
        $models = self::usualModels();

        return collect(self::USUAL)->map(fn (array $holds) => self::rows($holds, $models));
    }

    /** What "With kitchen" adds. */
    public static function kitchen(): Collection
    {
        return self::rows(self::KITCHEN, self::usualModels());
    }

    /**
     * Asset types of a usual room type that the shared list has no model for.
     *
     * @return array<int, string>
     */
    public static function missingTypes(string $name): array
    {
        return array_values(array_diff(array_keys(self::USUAL[$name] ?? []), self::usualModels()->keys()->all()));
    }

    /** @param  array<string, int>  $holds */
    private static function rows(array $holds, Collection $models): Collection
    {
        return collect($holds)->intersectByKeys($models)->map(fn (int $quantity, string $type) => (object) [
            'model_id' => $models[$type]->id, 'type' => $type, 'quantity' => $quantity, 'area' => $models[$type]->hams_area,
        ])->values();
    }

    /** The starter model by asset type, or another model of that type when the Super Admin removed or renamed it. */
    private static function usualModels(): Collection
    {
        return DB::table('models')->join('categories', 'categories.id', '=', 'models.category_id')
            ->whereNull('models.deleted_at')->whereNull('categories.deleted_at')->where('categories.category_type', 'asset')
            ->whereIn('categories.name', array_keys(self::TWO_BEDROOM))->orderBy('models.id')
            ->get(['models.id', 'models.name', 'categories.name as type', 'categories.hams_area'])->groupBy('type')
            ->map(fn (Collection $models, string $type) => $models->firstWhere('name', HamsModelSeeder::roomModel($type)) ?? $models->first());
    }
}
