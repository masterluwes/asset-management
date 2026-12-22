<?php

namespace App\Http\Requests;

use App\Http\Controllers\HamsDepartmentController;
use Illuminate\Contracts\Validation\Validator;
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
        // Optional (TI2-177): without one, the Property Admin manages every department of the property.
        'people.*.department_id' => 'nullable|integer',
    ];

    /**
     * A department must be an active one of the property picked in the same row; a Super Admin has none.
     */
    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator): void {
            foreach ((array) $this->input('people') as $row => $person) {
                $department = data_get($person, 'department_id');
                if (! is_numeric($department) || $validator->errors()->has("people.$row.department_id")) {
                    continue;
                }
                $property = data_get($person, 'role') === 'system' ? null : data_get($person, 'company_id');
                if (! is_numeric($property) || ! HamsDepartmentController::choices((int) $property)->where('id', (int) $department)->exists()) {
                    $validator->errors()->add("people.$row.department_id", trans('hams.department_not_in_property'));
                }
            }
        });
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
        return parent::messages() + [
            'people.*.company_id.required_unless' => trans('hams.property_required'),
        ];
    }
}
