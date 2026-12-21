<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Role change on the Property Admin users screen (TI2-176): between Staff and Maintenance Personnel, with a reason.
 */
class ChangePropertyUserRoleRequest extends Request
{
    protected $rules = [
        'role' => 'required|in:staff,maintenance',
        'reason' => 'required|string|max:1000',
    ];

    public function authorize(): bool
    {
        return Gate::allows('manage-property-users');
    }
}
