<?php

namespace App\Helpers;

use App\Http\Controllers\HamsDepartmentController;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The asset types (Snipe-IT asset categories) and models a property can use: the shared list, kept by the Super Admin,
 * and the property's own. Every HAMS list, filter and check reads them here, so one property never sees another's.
 */
class HamsCatalog
{
    /**
     * Department code that usually looks after an asset type. A property can choose another department for each type.
     */
    private const DEPARTMENTS = [
        'IT' => ['Television', 'Cable box', 'Wifi access point', 'Telephone', 'Sound system'],
        'HK' => ['Bathroom scale', 'Bedside lamp', 'Bedside table', 'Bed', 'Chair', 'Coffee machine', 'Coffee table', 'Curtain', 'Desk', 'Desk lamp',
            'Dining table', 'Electric kettle', 'Floor lamp', 'Hair dryer', 'Iron', 'Microwave', 'Minibar', 'Mirror', 'Sofa', 'Tumble dryer', 'Wardrobe',
            'Washing machine'],
        'SEC' => ['Door lock', 'In-room safe'],
        'FB' => ['Commercial oven', 'Dishwasher', 'Ice machine'],
    ];

    /** Other codes hotels use for the same departments. */
    private const SAME_CODES = ['HK' => ['HSK', 'HSKP'], 'FB' => ['FNB', 'F&B'], 'ENG' => ['ENGR', 'MNT'], 'SEC' => ['SCTY']];

    /** Used for every other type. */
    private const USUAL_DEPARTMENT = 'ENG';

    /** Asset types of the shared list and, with a property, that property's own. */
    public static function types(?int $property): Builder
    {
        return self::visible(DB::table('categories'), 'categories', $property)->where('categories.category_type', 'asset')->whereNull('categories.deleted_at');
    }

    /** Models of those asset types, joined to their type. */
    public static function models(?int $property): Builder
    {
        return self::visible(self::visible(DB::table('models')->join('categories', 'categories.id', '=', 'models.category_id'), 'categories', $property), 'models', $property)
            ->whereNull('models.deleted_at')->whereNull('categories.deleted_at')->where('categories.category_type', 'asset');
    }

    private static function visible(Builder $query, string $table, ?int $property): Builder
    {
        return $query->where(fn ($query) => $query->whereNull($table.'.hams_company_id')
            ->when($property, fn ($query) => $query->orWhere($table.'.hams_company_id', $property)));
    }

    /**
     * Whether a tag code is in use. A property's own type needs a code free in the shared list and in that property;
     * a shared one ($property null) must also be free of every property's own, or their tags would mix.
     */
    public static function codeTaken(string $code, ?int $property): bool
    {
        return DB::table('categories')->where('hams_code', $code)
            ->when($property, fn ($query) => $query->where(fn ($query) => $query->whereNull('hams_company_id')->orWhere('hams_company_id', $property)))
            ->exists();
    }

    /** Whether the property can already choose an asset type with this name. */
    public static function nameTaken(string $name, ?int $property, ?int $except = null): bool
    {
        return self::types($property)->whereRaw('lower(categories.name) = ?', [mb_strtolower($name)])
            ->when($except, fn ($query) => $query->where('categories.id', '!=', $except))->exists();
    }

    /**
     * The active department that looks after each asset type in a property, by type id: the one the property chose, else
     * the usual one when the property has it. A type without either is left out and must be chosen.
     *
     * @return Collection<array-key, \stdClass> id, name and hams_code
     */
    public static function departments(int $property): Collection
    {
        $departments = HamsDepartmentController::choices($property)->get(['id', 'name', 'hams_code']);
        $chosen = DB::table('hams_type_departments')->where('company_id', $property)->pluck('department_id', 'category_id');
        $usual = collect(self::DEPARTMENTS)->flatMap(fn (array $types, string $code) => array_fill_keys($types, $code));
        $byCode = fn (string $code) => $departments->firstWhere('hams_code', $code) ?? $departments->whereIn('hams_code', self::SAME_CODES[$code] ?? [])->first();

        return self::types($property)->pluck('categories.name', 'categories.id')
            ->map(fn (string $name, int $id) => $departments->firstWhere('id', $chosen[$id] ?? null)
                ?? $byCode($usual[$name] ?? self::USUAL_DEPARTMENT))
            ->filter();
    }

    public static function setDepartment(int $property, int $type, int $department): void
    {
        DB::table('hams_type_departments')->upsert(['company_id' => $property, 'category_id' => $type, 'department_id' => $department,
            'created_at' => now(), 'updated_at' => now()], ['company_id', 'category_id'], ['department_id', 'updated_at']);
    }

    /** Adds an asset type with its first model; $property null adds it to the shared list. */
    public static function add(?int $property, string $name, ?string $area, string $code, string $model, ?string $maker = null): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $type = DB::table('categories')->insertGetId(['name' => $name, 'category_type' => 'asset', 'hams_code' => $code, 'hams_area' => $area,
            'hams_company_id' => $property, 'created_by' => auth()->id()] + $now);
        self::addModel($property, $type, $model, $maker);

        return $type;
    }

    public static function addModel(?int $property, int $type, string $model, ?string $maker = null): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $makerId = $maker ? DB::table('manufacturers')->whereRaw('lower(name) = ?', [mb_strtolower($maker)])->whereNull('deleted_at')->value('id')
            ?? DB::table('manufacturers')->insertGetId(['name' => $maker] + $now) : null;

        return DB::table('models')->insertGetId(['name' => $model, 'category_id' => $type, 'manufacturer_id' => $makerId,
            'hams_company_id' => $property, 'created_by' => auth()->id()] + $now);
    }
}
