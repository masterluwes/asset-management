<?php

namespace App\Http\Requests;

use App\Http\Controllers\HamsDepartmentController;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Invite form on the Property Admin users and permissions screen. The property comes from the
 * Property Admin, never the request, and any role or permission outside these lists is refused.
 * The ticked extra permissions apply to everyone in the batch.
 */
class InvitePropertyUserRequest extends InvitePeopleRequest
{
    protected $rules = [
        'people.*.first_name' => 'required|string|max:191',
        'people.*.last_name' => 'nullable|string|max:191',
        'people.*.role' => 'required|in:staff,maintenance',
        'permissions' => 'nullable|array',
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Only the HAMS permission list; an admin permission or any other key is refused.
        // A department of the Property Admin's own property. A Property Admin with a department always invites into it (controller).
        $departments = HamsDepartmentController::choices((int) auth()->user()->companies->first()?->id)->pluck('id')->all();

        return parent::rules() + [
            'permissions.*' => Rule::in(array_keys(User::HAMS_PERMISSIONS)),
            'people.*.department_id' => ['nullable', 'integer', Rule::in($departments)],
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
        return parent::messages() + [
            'permissions.*.in' => trans('hams.permission_not_allowed'),
        ];
    }
}
