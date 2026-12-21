<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\RealEmail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Only the HAMS permission list; an admin permission or any other key is refused.
        // The email must reach a real person (TI2-174); bail keeps the DNS lookup off an address that already failed.
        return ['email' => ['bail', ...explode('|', $this->rules['email']), app(RealEmail::class)]]
            + $this->rules + ['permissions.*' => Rule::in(array_keys(User::HAMS_PERMISSIONS))];
    }

    public function authorize(): bool
    {
        return Gate::allows('manage-property-users');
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
            'permissions.*.in' => trans('hams.permission_not_allowed'),
        ];
    }
}
