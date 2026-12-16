<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

/**
 * Revoking or restoring a Staff or Maintenance Personnel account on the Property Admin screen.
 */
class PropertyUserAccessRequest extends Request
{
    protected $rules = [
        'reason' => 'required|string|max:1000',
    ];

    public function authorize(): bool
    {
        return Gate::allows('manage-property-users');
    }
}
