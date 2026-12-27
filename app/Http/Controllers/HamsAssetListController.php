<?php

namespace App\Http\Controllers;

use App\Helpers\HamsCatalog;
use App\Helpers\HamsRoomTypes;
use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The asset types a property can use: the shared list plus its own (such as a Jacuzzi), with the department that looks
 * after each. A property's own types are never shown or mentioned to another property.
 */
class HamsAssetListController extends Controller
{
    use ResolvesHamsProperty;

    public function index(): View
    {
        $property = $this->propertyFor('manage_rooms');
        $order = array_flip(HamsRoomTypes::AREAS);

        return view('hams.locations.asset-list', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'areas' => HamsCatalog::types($property)->orderBy('categories.name')
                ->get(['id', 'name', 'hams_code', 'hams_area', 'hams_company_id'])
                ->groupBy(fn (object $type) => (string) $type->hams_area)->sortKeysUsing(fn (string $a, string $b) => ($order[$a] ?? count($order)) <=> ($order[$b] ?? count($order))),
            'looksAfter' => HamsCatalog::departments($property),
            'departments' => HamsDepartmentController::choices($property)->orderBy('name')->get(['id', 'name', 'hams_code']),
        ]);
    }

    /** Saves the department of every type on the page at once. Assets already registered keep theirs. */
    public function update(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $data = $request->validate([
            'departments' => ['required', 'array'],
            'departments.*' => ['nullable', 'integer', Rule::in(HamsDepartmentController::choices($property)->pluck('id'))],
        ], ['departments.*' => trans('hams/departments.invalid')]);
        $types = HamsCatalog::types($property)->whereIn('categories.id', array_keys($data['departments']))->pluck('categories.id');
        abort_unless($types->count() === count($data['departments']), 404);
        $now = HamsCatalog::departments($property);
        DB::transaction(function () use ($property, $data, $now) {
            foreach (array_filter($data['departments']) as $type => $department) {
                if ((int) $department !== (int) ($now[$type]->id ?? 0)) {
                    HamsCatalog::setDepartment($property, (int) $type, (int) $department);
                }
            }
        });

        return back()->with('success', trans('hams/rooms.departments_saved'));
    }

    /** Adds an asset type only this property has. */
    public function store(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $request->merge(['own_name' => self::tidy($request->input('own_name')),
            'own_code' => is_string($request->input('own_code')) ? strtoupper(trim($request->input('own_code'))) : $request->input('own_code')]);
        $name = $request->input('own_name');
        $taken = is_string($name) && HamsCatalog::nameTaken($name, $property) ? [$name] : [];
        $data = $request->validate([
            'own_name' => ['required', 'string', 'max:100', Rule::notIn($taken)],
            'own_area' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
            'own_department' => ['required', ...array_slice(HamsDepartmentController::rule($property, $request->input('own_department')), 1)],
            'own_code' => ['required', 'string', HamsDepartmentController::CODE_RULE],
        ], ['own_name.not_in' => trans('hams/rooms.own_name_taken', ['name' => $taken[0] ?? '']), 'own_code.regex' => trans('hams/departments.code_format'), 'own_area.*' => trans('hams/room-classes.area_invalid'), 'own_department.*' => trans('hams/departments.invalid')],
            ['own_name' => trans('hams/rooms.own_name'), 'own_code' => trans('hams/rooms.own_code')]);
        DB::transaction(function () use ($property, $data) {
            // One at a time per property, so two people cannot take the same code.
            DB::table('companies')->where('id', $property)->lockForUpdate()->value('id');
            if (HamsCatalog::codeTaken($data['own_code'], $property)) {
                throw ValidationException::withMessages(['own_code' => trans('hams/departments.types.code_taken')]);
            }
            $type = HamsCatalog::add($property, $data['own_name'], $data['own_area'] ?? null, $data['own_code'], $data['own_name']);
            HamsCatalog::setDepartment($property, $type, (int) $data['own_department']);
        });

        return back()->with('success', trans('hams/rooms.own_added', ['name' => $data['own_name']]));
    }

    /** Removes one of the property's own types while no asset uses it, also from its room types. */
    public function destroy(int $type): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $found = HamsCatalog::types($property)->where('categories.id', $type)->where('categories.hams_company_id', $property)->first(['id', 'name']) ?? abort(404);
        DB::transaction(function () use ($found) {
            $models = DB::table('models')->where('category_id', $found->id)->lockForUpdate()->pluck('id');
            // Retired and removed assets count too: their history still names the type.
            if (DB::table('assets')->whereIn('model_id', $models)->exists()) {
                throw ValidationException::withMessages(['type' => trans('hams/rooms.own_in_use', ['name' => $found->name])]);
            }
            DB::table('hams_room_class_items')->whereIn('model_id', $models)->delete();
            DB::table('hams_room_none')->where('category_id', $found->id)->delete();
            DB::table('hams_type_departments')->where('category_id', $found->id)->delete();
            DB::table('models')->whereIn('id', $models)->update(['deleted_at' => now()]);
            // The code becomes free again: no tag was ever made with it.
            DB::table('categories')->where('id', $found->id)->update(['deleted_at' => now(), 'hams_code' => null]);
        });

        return back()->with('success', trans('hams/rooms.own_removed', ['name' => $found->name]));
    }

    private static function tidy(mixed $value): mixed
    {
        return is_string($value) ? preg_replace('/\s+/u', ' ', trim($value)) : $value;
    }
}
