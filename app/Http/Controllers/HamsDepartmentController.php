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
 * Departments are deactivated, never deleted: assets keep theirs, but new assets cannot be given an inactive one.
 */
class HamsDepartmentController extends Controller
{
    use ResolvesHamsProperty;

    /** Starter list offered to a property with no departments yet: name => code. */
    public const STARTER = [
        'Executive' => 'EXEC',
        'Accounting' => 'ACC',
        'IT' => 'IT',
        'Engineering' => 'ENG',
        'Front Office' => 'FO',
        'Housekeeping' => 'HK',
        'F&B' => 'FB',
        'Security' => 'SEC',
    ];

    public const CODE_RULE = 'regex:/^[A-Z]{2,4}$/';

    public function index(): View
    {
        $property = $this->propertyFor('manage_departments');
        $counts = DB::table('assets')->where('company_id', $property)->whereNull('deleted_at')
            ->whereNotNull('hams_department_id')->groupBy('hams_department_id')->pluck(DB::raw('count(*)'), 'hams_department_id');

        return view('hams.departments.index', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'departments' => self::departments($property)->orderByDesc('hams_active')->orderBy('name')->get(['id', 'name', 'hams_code', 'hams_active']),
            'assetCounts' => $counts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_departments');
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name'),
            'code' => is_string($request->input('code')) ? strtoupper(trim($request->input('code'))) : $request->input('code')]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', self::CODE_RULE],
        ], ['code.regex' => trans('hams/departments.code_format')]);
        $this->ensureUnique($property, 'hams_code', $data['code'], 'code');
        $this->ensureUnique($property, 'name', $data['name'], 'name');

        try {
            $this->insert($property, $data['name'], $data['code']);
        } catch (UniqueConstraintViolationException) {
            // Two admins adding the same code at once: the database index decides.
            throw ValidationException::withMessages(['code' => trans('hams/departments.code_taken')]);
        }

        return back()->with('success', trans('hams/departments.created', ['name' => $data['name'], 'code' => $data['code']]));
    }

    /**
     * Adds the starter departments the property does not have yet; any whose name or code is taken is skipped.
     */
    public function starter(): RedirectResponse
    {
        $property = $this->propertyFor('manage_departments');
        $added = DB::transaction(function () use ($property) {
            DB::table('companies')->where('id', $property)->lockForUpdate()->value('id');
            $existing = self::departments($property)->get(['name', 'hams_code']);
            $names = $existing->pluck('name')->map(fn ($name) => mb_strtolower($name))->all();
            $codes = $existing->pluck('hams_code')->all();
            $added = 0;
            foreach (self::STARTER as $name => $code) {
                if (! in_array(mb_strtolower($name), $names, true) && ! in_array($code, $codes, true)) {
                    $this->insert($property, $name, $code);
                    $added++;
                }
            }

            return $added;
        });

        return back()->with('success', trans_choice('hams/departments.starter_added', $added, ['count' => $added]));
    }

    public function update(Request $request, int $department): RedirectResponse
    {
        $property = $this->propertyFor('manage_departments');
        $this->department($property, $department);
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $this->ensureUnique($property, 'name', $data['name'], 'name', $department);

        // Only the name: the code is in asset tags, so it is never taken from the request.
        DB::table('departments')->where('id', $department)->update(['name' => $data['name'], 'updated_at' => now()]);

        return back()->with('success', trans('hams/departments.saved', ['name' => $data['name']]));
    }

    /** Deactivates or reactivates a department; assets that have it keep it either way. */
    public function setActive(Request $request, int $department): RedirectResponse
    {
        $property = $this->propertyFor('manage_departments');
        $record = $this->department($property, $department);
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];
        DB::table('departments')->where('id', $department)->update(['hams_active' => (bool) $active, 'updated_at' => now()]);

        return back()->with('success', trans('hams/departments.'.($active ? 'reactivated' : 'deactivated'), ['name' => $record->name]));
    }

    /** HAMS departments of a property: those with a code, active or not. */
    public static function departments(int $property): Builder
    {
        return DB::table('departments')->where('company_id', $property)->whereNotNull('hams_code')->whereNull('deleted_at');
    }

    /** Departments an asset may be given: the active ones, plus the one it already has. */
    public static function choices(int $property, ?int $current = null): Builder
    {
        return self::departments($property)->where(fn ($query) => $query->where('hams_active', true)
            ->when($current, fn ($query, $id) => $query->orWhere('id', $id)));
    }

    /**
     * Optional department of an asset: one of the property's active departments, or the one it already has.
     * Another property's department is logged as a blocked cross-property request and refused like a missing one.
     *
     * @return array<int, mixed>
     */
    public static function rule(int $property, mixed $value, ?int $current = null): array
    {
        if (is_numeric($value) && DB::table('departments')->where('id', (int) $value)->where('company_id', '!=', $property)->exists()) {
            SecurityLog::blockedCrossPropertyRequest(request(), Department::class, [(int) $value]);
        }

        return ['nullable', 'integer', Rule::in(self::choices($property, $current)->pluck('id')->all())];
    }

    private function insert(int $property, string $name, string $code): void
    {
        DB::table('departments')->insert([
            'name' => $name, 'hams_code' => $code, 'hams_active' => true, 'company_id' => $property,
            'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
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
