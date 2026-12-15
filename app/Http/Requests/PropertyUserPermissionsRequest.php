<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Turning a Staff or Maintenance Personnel account's extra HAMS permissions on or off.
 * Anything outside the fixed list, such as an admin permission, is refused.
 */
class PropertyUserPermissionsRequest extends Request
{
    protected $rules = [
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
            'permissions.*.in' => trans('hams.permission_not_allowed'),
        ];
    }
}
