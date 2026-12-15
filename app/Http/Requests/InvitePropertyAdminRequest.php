<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Invite form on the Super Admin user access screen. Only these fields are read,
 * so a request cannot pick a role, group, permission or password.
 */
class InvitePropertyAdminRequest extends Request
{
    protected $rules = [
        'first_name' => 'required|string|max:191',
        'last_name' => 'nullable|string|max:191',
        // Accounts are never deleted, so this also covers revoked accounts. HAMS usernames are emails.
        'email' => 'required|email|max:191|unique:users,email|unique:users,username',
        'company_id' => 'required|integer|exists:companies,id',
    ];

    public function authorize(): bool
    {
        return Gate::allows('manage-property-access');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => trans('hams.email_taken'),
        ];
    }
}
