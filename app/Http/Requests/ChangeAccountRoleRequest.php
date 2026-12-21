<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Role change on the Super Admin user access screen (TI2-176): up to Property Admin or down to Staff, with a reason.
 * No other role can be asked for, so a crafted request cannot create a Super Admin.
 */
class ChangeAccountRoleRequest extends Request
{
    protected $rules = [
        'role' => 'required|in:property,staff',
        'reason' => 'required|string|max:1000',
    ];

    public function authorize(): bool
    {
        return Gate::allows('manage-property-access');
    }
}
