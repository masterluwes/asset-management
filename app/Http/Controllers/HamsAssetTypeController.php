<?php

namespace App\Http\Controllers;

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
            'types' => self::types()->leftJoin('models', fn ($join) => $join->on('models.category_id', '=', 'categories.id')->whereNull('models.deleted_at'))
                ->groupBy('categories.id', 'categories.name', 'categories.hams_code', 'categories.hams_area')
                ->orderByRaw('categories.hams_code IS NOT NULL')->orderBy('categories.name')
                ->get(['categories.id', 'categories.name', 'categories.hams_code', 'categories.hams_area', DB::raw('count(models.id) as models')]),
            'suggestions' => HamsModelSeeder::CODES,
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

    /** Asset categories that HAMS models use. */
    private static function types()
    {
        return DB::table('categories')->where('category_type', 'asset')->whereNull('categories.deleted_at');
    }

    /** The Super Admin group, or the break-glass Snipe-IT superuser. */
    private function authorizeSuperAdmin(): void
    {
        abort_unless(auth()->user()->hamsRole() === 'system' || auth()->user()->isSuperUser(), 403);
    }
}
