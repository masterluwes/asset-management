<?php

namespace App\Http\Requests;

use App\Http\Controllers\HamsDepartmentController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Setting an account's department on the Super Admin user access screen (TI2-177): one of the active departments
 * of the account's one property, the one it already has, or none (a Property Admin then manages the whole property).
 */
class ChangeAccountDepartmentRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = (int) $this->route('user');
        $properties = DB::table('company_user')->where('user_id', $user)->pluck('company_id');
        $current = DB::table('users')->where('id', $user)->value('department_id');
        // No single property means no department can be given; the controller says why.
        $choices = $properties->count() === 1
            ? HamsDepartmentController::choices((int) $properties->first(), $current ? (int) $current : null)->pluck('id')->all()
            : [];

        return ['department_id' => ['nullable', 'integer', Rule::in($choices)]];
    }

    public function authorize(): bool
    {
        return Gate::allows('manage-property-access');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['department_id.*' => trans('hams.department_not_in_property')];
    }
}
