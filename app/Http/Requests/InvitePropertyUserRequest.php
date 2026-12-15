<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Invite form on the Property Admin users and permissions screen. The property comes from the
 * Property Admin, never the request, and any role or permission outside these lists is refused.
 */
class InvitePropertyUserRequest extends Request
{
    protected $rules = [
        'first_name' => 'required|string|max:191',
        'last_name' => 'nullable|string|max:191',
        // Accounts are never deleted, so this also covers revoked accounts. HAMS usernames are emails.
        'email' => 'required|email|max:191|unique:users,email|unique:users,username',
        'role' => 'required|in:staff,maintenance',
        'permissions' => 'nullable|array',
        // Keep in step with PropertyUsersController::PERMISSIONS.
        'permissions.*' => 'in:manage_assets,verify_repairs,export_records',
    ];

    public function authorize(): bool
    {
        return Gate::allows('manage-property-users');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => trans('hams.email_taken'),
            'permissions.*.in' => trans('hams.permission_not_allowed'),
        ];
    }
}
