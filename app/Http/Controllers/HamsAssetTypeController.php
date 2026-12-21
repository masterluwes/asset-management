<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Short codes of the shared asset types (Snipe-IT asset categories) for asset tags (TI2-180), e.g. Air conditioner = AC.
 * Kept by the Super Admin, like the shared model list; a code is set once and never changes, because tags contain it.
 */
class HamsAssetTypeController extends Controller
{
    public function index(): View
    {
        $this->authorizeSuperAdmin();

        return view('hams.asset-types.index', [
            'types' => self::types()->leftJoin('models', fn ($join) => $join->on('models.category_id', '=', 'categories.id')->whereNull('models.deleted_at'))
                ->groupBy('categories.id', 'categories.name', 'categories.hams_code')
                ->orderByRaw('categories.hams_code IS NOT NULL')->orderBy('categories.name')
                ->get(['categories.id', 'categories.name', 'categories.hams_code', DB::raw('count(models.id) as models')]),
        ]);
    }

    public function update(Request $request, int $category): RedirectResponse
    {
        $this->authorizeSuperAdmin();
        $type = self::types()->where('id', $category)->first(['id', 'name', 'hams_code']);
        abort_unless($type, 404);
        if ($type->hams_code !== null) {
            throw ValidationException::withMessages(['code' => trans('hams/departments.types.locked')]);
        }
        $request->merge(['code' => is_string($request->input('code')) ? strtoupper(trim($request->input('code'))) : $request->input('code')]);
        $code = $request->validate(['code' => ['required', 'string', HamsDepartmentController::CODE_RULE]],
            ['code.regex' => trans('hams/departments.code_format')])['code'];
        if (DB::table('categories')->where('hams_code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => trans('hams/departments.types.code_taken')]);
        }

        try {
            // Only while still empty, so two Super Admins cannot overwrite each other's code.
            DB::table('categories')->where('id', $category)->whereNull('hams_code')->update(['hams_code' => $code, 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => trans('hams/departments.types.code_taken')]);
        }

        return back()->with('success', trans('hams/departments.types.saved', ['code' => $code, 'name' => $type->name]));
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
