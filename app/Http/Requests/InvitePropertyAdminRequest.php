<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Invite form on the Super Admin user access screen. Only these fields are read,
 * so a request cannot pick a group, permission or password.
 */
class InvitePropertyAdminRequest extends Request
{
    protected $rules = [
        'first_name' => 'required|string|max:191',
        'last_name' => 'nullable|string|max:191',
        // Accounts are never deleted, so this also covers revoked accounts. HAMS usernames are emails.
        'email' => 'required|email|max:191|unique:users,email|unique:users,username',
        // Only the break-glass account may pick "system" (Super Admin); the controller refuses it for everyone else.
        'role' => 'nullable|in:property,system',
        'company_id' => 'required_unless:role,system|nullable|integer|exists:companies,id',
    ];

    public function authorize(): bool
    {
        return Gate::allows('manage-property-access');
    }

    protected function prepareForValidation(): void
    {
        // SQLite compares text case by case, so STAFF@ and staff@ would both pass the unique check.
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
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
