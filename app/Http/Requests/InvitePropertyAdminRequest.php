<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Invite form on the Super Admin user access screen. Only these fields are read,
 * so a request cannot pick a group, permission or password.
 */
class InvitePropertyAdminRequest extends InvitePeopleRequest
{
    protected $rules = [
        'people.*.first_name' => 'required|string|max:191',
        'people.*.last_name' => 'nullable|string|max:191',
        // Only the break-glass account may pick "system" (Super Admin); the controller refuses it for everyone else.
        'people.*.role' => 'nullable|in:property,system',
        'people.*.company_id' => 'required_unless:people.*.role,system|nullable|integer|exists:companies,id',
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
        return parent::messages() + [
            'people.*.company_id.required_unless' => trans('hams.property_required'),
        ];
    }
}
