<?php

namespace App\Http\Traits;

trait ResolvesHamsProperty
{
    /**
     * The one active property of the signed-in user, set by HamsPropertyAccess.
     * Super Admins never reach operational data.
     *
     * @param  array<int, string>  $roles  HAMS roles allowed through, see User::hamsRole()
     */
    private function propertyId(array $roles = ['property', 'staff', 'maintenance']): int
    {
        abort_unless(in_array(auth()->user()->hamsRole(), $roles, true), 403);
        $ids = request()->attributes->get('hamsCompanyIds', []);
        abort_unless(count($ids) === 1, 403);

        return (int) $ids[0];
    }
}
