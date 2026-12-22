<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The ticked rights of each role (TI2-179), for the review page and for the save, which also needs a reason.
 * A role or right outside User::HAMS_ROLE_RIGHTS is refused, so nobody can touch the Super Admin role or hand its rights out.
 */
class ChangeRoleRightsRequest extends Request
{
    public function authorize(): bool
    {
        return Gate::allows('manage-property-access');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['rights' => ['required', 'array:'.implode(',', array_keys(User::HAMS_ROLE_RIGHTS))]];
        foreach (User::HAMS_ROLE_RIGHTS as $role => $rights) {
            $rules["rights.$role"] = ['array'];
            // The form sends one empty value per role, so a role with every box unticked still arrives.
            $rules["rights.$role.*"] = ['nullable', Rule::in(array_keys($rights))];
        }

        return $this->isMethod('POST') ? $rules + ['reason' => 'required|string|max:1000', 'version' => 'required|string'] : $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rights.*' => trans('hams/role-rights.not_allowed'),
            'rights.*.*' => trans('hams/role-rights.not_allowed'),
            'rights.*.*.*' => trans('hams/role-rights.not_allowed'),
            'reason.required' => trans('hams/role-rights.reason_required'),
        ];
    }
}
