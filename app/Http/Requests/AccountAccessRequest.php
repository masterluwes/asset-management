<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Revoking or restoring an account on the Super Admin user access screen.
 */
class AccountAccessRequest extends Request
{
    protected $rules = [
        'reason' => 'required|string|max:1000',
        'also_revoke' => 'nullable|array',
        'also_revoke.*' => 'integer',
    ];

    public function authorize(): bool
    {
        return Gate::allows('manage-property-access');
    }
}
