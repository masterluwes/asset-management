<?php

namespace App\Http\Requests;

use App\Http\Controllers\HamsDepartmentController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Moving a person to another department on the Property Admin users screen (TI2-177): one of the property's
 * active departments, the one the person already has, or none.
 */
class ChangePropertyUserDepartmentRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = DB::table('users')->where('id', (int) $this->route('user'))->value('department_id');

        return [
            'department_id' => HamsDepartmentController::rule((int) auth()->user()->companies->first()?->id, $this->input('department_id'), $current ? (int) $current : null),
        ];
    }

    public function authorize(): bool
    {
        return Gate::allows('manage-property-users');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['department_id.*' => trans('hams.department_not_in_property')];
    }
}
