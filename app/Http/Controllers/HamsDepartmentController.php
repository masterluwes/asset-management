<?php

namespace App\Http\Controllers;

use App\Helpers\SecurityLog;
use App\Http\Traits\ResolvesHamsProperty;
use App\Models\Department;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Departments of the signed-in Property Admin's property (TI2-180), stored as Snipe-IT departments with a short code.
 * The code goes into asset tags, so it never changes once a department is created; only the name can.
 */
class HamsDepartmentController extends Controller
{
    use ResolvesHamsProperty;

    public function index(): View
    {
        $property = $this->propertyId(['property']);
        $counts = DB::table('assets')->where('company_id', $property)->whereNull('deleted_at')
            ->whereNotNull('hams_department_id')->groupBy('hams_department_id')->pluck(DB::raw('count(*)'), 'hams_department_id');

        return view('hams.departments.index', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'departments' => self::departments($property)->orderBy('name')->get(['id', 'name', 'hams_code']),
            'assetCounts' => $counts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $property = $this->propertyId(['property']);
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name'),
            'code' => is_string($request->input('code')) ? strtoupper(trim($request->input('code'))) : $request->input('code')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'regex:/^[A-Z0-9]{2,6}$/'],
        ], ['code.regex' => trans('hams/departments.code_format')]);
        $this->ensureUnique($property, 'hams_code', $data['code'], 'code');
        $this->ensureUnique($property, 'name', $data['name'], 'name');

        try {
            DB::table('departments')->insert([
                'name' => $data['name'], 'hams_code' => $data['code'], 'company_id' => $property,
                'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two admins adding the same code at once: the database index decides.
            throw ValidationException::withMessages(['code' => trans('hams/departments.code_taken')]);
        }

        return back()->with('success', trans('hams/departments.created', ['name' => $data['name'], 'code' => $data['code']]));
    }

    public function update(Request $request, int $department): RedirectResponse
    {
        $property = $this->propertyId(['property']);
        $this->department($property, $department);
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $this->ensureUnique($property, 'name', $data['name'], 'name', $department);

        // Only the name: the code is in asset tags, so it is never taken from the request.
        DB::table('departments')->where('id', $department)->update(['name' => $data['name'], 'updated_at' => now()]);

        return back()->with('success', trans('hams/departments.saved', ['name' => $data['name']]));
    }

    /** HAMS departments of a property: those with a code. */
    public static function departments(int $property): Builder
    {
        return DB::table('departments')->where('company_id', $property)->whereNotNull('hams_code')->whereNull('deleted_at');
    }

    /**
     * Optional department of an asset: one of the property's own. Another property's department is logged as a
     * blocked cross-property request and gets the same answer as one that does not exist.
     *
     * @return array<int, mixed>
     */
    public static function rule(int $property, mixed $value): array
    {
        if (is_numeric($value) && DB::table('departments')->where('id', (int) $value)->where('company_id', '!=', $property)->exists()) {
            SecurityLog::blockedCrossPropertyRequest(request(), Department::class, [(int) $value]);
        }

        return ['nullable', 'integer', Rule::exists('departments', 'id')
            ->where(fn ($query) => $query->where('company_id', $property)->whereNotNull('hams_code')->whereNull('deleted_at'))];
    }

    private function department(int $property, int $id): object
    {
        $department = self::departments($property)->where('id', $id)->first();
        if (! $department) {
            if (DB::table('departments')->where('id', $id)->where('company_id', '!=', $property)->exists()) {
                SecurityLog::blockedCrossPropertyRequest(request(), Department::class, [$id]);
            }
            abort(404);
        }

        return $department;
    }

    /** Codes and names are unique within the property, ignoring case. */
    private function ensureUnique(int $property, string $column, string $value, string $field, ?int $ignore = null): void
    {
        if (self::departments($property)->when($ignore, fn ($query, $id) => $query->where('id', '!=', $id))
            ->whereRaw("LOWER($column) = ?", [mb_strtolower($value)])->exists()) {
            throw ValidationException::withMessages([$field => trans('hams/departments.'.$field.'_taken')]);
        }
    }
}
