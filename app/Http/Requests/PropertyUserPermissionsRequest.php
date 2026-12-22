<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Turning a Staff or Maintenance Personnel account's extra HAMS permissions on or off.
 * Anything outside the fixed list, such as an admin permission, is refused.
 */
class PropertyUserPermissionsRequest extends Request
{
    protected $rules = [
        'permissions' => 'nullable|array',
        'extra_work' => 'nullable|boolean',
        'extra_work_was' => 'nullable|boolean',
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Only the HAMS permission list; an admin permission or any other key is refused.
        return $this->rules + ['permissions.*' => Rule::in(array_keys(User::HAMS_PERMISSIONS))];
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
        return [
            'permissions.*.in' => trans('hams.permission_not_allowed'),
        ];
    }
}
