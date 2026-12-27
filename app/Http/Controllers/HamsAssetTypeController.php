<?php

namespace App\Http\Controllers;

use App\Helpers\HamsCatalog;
use App\Helpers\HamsRoomTypes;
use Database\Seeders\HamsModelSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Short codes of the shared asset types (Snipe-IT asset categories) for asset tags (TI2-180), e.g. Air conditioner = AC,
 * and the part of a room each type is usually in (TI2-183). Kept by the Super Admin, like the shared model list; a code
 * is set once and never changes, because tags contain it.
 */
class HamsAssetTypeController extends Controller
{
    public function index(): View
    {
        $this->authorizeSuperAdmin();

        return view('hams.asset-types.index', [
            'types' => self::types()->leftJoin('models', fn ($join) => $join->on('models.category_id', '=', 'categories.id')->whereNull('models.deleted_at')->whereNull('models.hams_company_id'))
                ->groupBy('categories.id', 'categories.name', 'categories.hams_code', 'categories.hams_area')
                ->orderByRaw('categories.hams_code IS NOT NULL')->orderBy('categories.name')
                ->get(['categories.id', 'categories.name', 'categories.hams_code', 'categories.hams_area', DB::raw('count(models.id) as models')]),
            'suggestions' => HamsModelSeeder::CODES,
            'models' => HamsCatalog::models(null)->leftJoin('manufacturers', 'manufacturers.id', '=', 'models.manufacturer_id')->orderBy('models.name')
                ->get(['models.id', 'models.name', 'models.category_id', 'manufacturers.name as maker'])->groupBy('category_id'),
        ]);
    }

    /**
     * Saves every code and usual area on the page at once; when one of them is wrong, none is saved.
     */
    public function update(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin();
        $data = $request->validate([
            'codes' => ['required_without:areas', 'array'], 'codes.*' => ['nullable', 'string', 'max:191'],
            'areas' => ['array'], 'areas.*' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
        ], ['areas.*' => trans('hams/room-classes.area_invalid')]);
        $areas = collect($data['areas'] ?? []);
        $codes = collect($data['codes'] ?? [])
            ->map(fn (?string $code) => strtoupper(trim((string) $code)))->filter(fn (string $code) => $code !== '');
        if ($codes->isEmpty() && $areas->isEmpty()) {
            throw ValidationException::withMessages(['codes' => trans('hams/departments.types.none_typed')]);
        }
        $types = self::types()->whereIn('id', $codes->keys())->pluck('hams_code', 'id');
        abort_unless($types->count() === $codes->count() && self::types()->whereIn('id', $areas->keys())->count() === $areas->count(), 404);

        $taken = DB::table('categories')->whereIn('hams_code', $codes)->pluck('hams_code');
        $typedTwice = $codes->duplicates();
        $problems = $codes->map(fn (string $code, int $id) => match (true) {
            $types[$id] !== null => trans('hams/departments.types.locked'),
            validator(['code' => $code], ['code' => HamsDepartmentController::CODE_RULE])->fails() => trans('hams/departments.code_format'),
            $taken->contains($code), $typedTwice->contains($code) => trans('hams/departments.types.code_taken'),
            default => null,
        })->filter();
        if ($problems->isNotEmpty()) {
            throw ValidationException::withMessages($problems->mapWithKeys(fn (string $problem, int $id) => ['codes.'.$id => $problem])->all());
        }

        try {
            DB::transaction(function () use ($codes, $areas) {
                foreach ($codes as $id => $code) {
                    // Only while still empty, so two Super Admins cannot overwrite each other's code.
                    DB::table('categories')->where('id', $id)->whereNull('hams_code')->update(['hams_code' => $code, 'updated_at' => now()]);
                }
                foreach ($areas->groupBy(fn (?string $area) => (string) $area, true) as $area => $rows) {
                    DB::table('categories')->whereIn('id', $rows->keys())->update(['hams_area' => $area ?: null]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codes' => trans('hams/departments.types.code_taken')]);
        }

        return back()->with('success', $areas->isNotEmpty() ? trans('hams/departments.types.types_saved') : trans_choice('hams/departments.types.saved', $codes->count(), ['count' => $codes->count()]));
    }

    /** The page that adds an asset type or another model of one to the shared list. */
    public function create(): View
    {
        $this->authorizeSuperAdmin();

        return view('hams.asset-types.create', ['types' => self::types()->orderBy('name')->get(['id', 'name', 'hams_code'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin();
        $tidy = fn (mixed $value) => is_string($value) ? preg_replace('/\s+/u', ' ', trim($value)) : $value;
        $request->merge(array_map($tidy, $request->only('name', 'model', 'maker')) + ['code' => is_string($request->input('code')) ? strtoupper(trim($request->input('code'))) : null]);
        $new = $request->input('type_id') === 'new';
        [$name, $code] = [$request->input('name'), $request->input('code')];
        $data = $request->validate([
            'type_id' => ['required', Rule::in(['new', ...self::types()->pluck('id')->map(fn ($id) => (string) $id)->all()])],
            'model' => ['required', 'string', 'max:255'],
            'maker' => ['nullable', 'string', 'max:255'],
            ...$new ? [
                'name' => ['required', 'string', 'max:100', Rule::notIn(is_string($name) && HamsCatalog::nameTaken($name, null) ? [$name] : [])],
                'code' => ['required', 'string', HamsDepartmentController::CODE_RULE, Rule::notIn($code && HamsCatalog::codeTaken($code, null) ? [$code] : [])],
                'area' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
            ] : [],
        ], ['type_id.*' => trans('hams/departments.types.choose_type'), 'name.not_in' => trans('hams/departments.types.name_taken'), 'code.not_in' => trans('hams/departments.types.code_taken'), 'code.regex' => trans('hams/departments.code_format'), 'area.*' => trans('hams/room-classes.area_invalid')]);
        if (! $new && HamsCatalog::models(null)->where('categories.id', $data['type_id'])->whereRaw('lower(models.name) = ?', [mb_strtolower($data['model'])])->exists()) {
            throw ValidationException::withMessages(['model' => trans('hams/departments.types.model_taken')]);
        }
        DB::transaction(fn () => $new ? HamsCatalog::add(null, $data['name'], $data['area'] ?? null, $data['code'], $data['model'], $data['maker'] ?? null)
            : HamsCatalog::addModel(null, (int) $data['type_id'], $data['model'], $data['maker'] ?? null));

        return to_route('hams.asset-types.index')->with('success', trans('hams/departments.types.model_added', ['model' => $data['model']]));
    }

    /** Takes a model off the shared list while no asset or room type uses it. */
    public function destroyModel(int $model): RedirectResponse
    {
        $this->authorizeSuperAdmin();
        $found = HamsCatalog::models(null)->where('models.id', $model)->first(['models.id', 'models.name']) ?? abort(404);
        if (DB::table('assets')->where('model_id', $model)->exists() || DB::table('hams_room_class_items')->where('model_id', $model)->exists()) {
            throw ValidationException::withMessages(['model' => trans('hams/departments.types.model_in_use', ['model' => $found->name])]);
        }
        DB::table('models')->where('id', $model)->update(['deleted_at' => now()]);

        return back()->with('success', trans('hams/departments.types.model_removed', ['model' => $found->name]));
    }

    /** Asset types of the shared list. A property's own are not shown here. */
    private static function types()
    {
        return HamsCatalog::types(null);
    }

    /** The Super Admin group, or the break-glass Snipe-IT superuser. */
    private function authorizeSuperAdmin(): void
    {
        abort_unless(auth()->user()->hamsRole() === 'system' || auth()->user()->isSuperUser(), 403);
    }
}
