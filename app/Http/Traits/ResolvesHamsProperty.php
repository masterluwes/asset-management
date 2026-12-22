<?php

namespace App\Http\Traits;

use App\Helpers\SecurityLog;
use App\Models\Location;
use Illuminate\Support\Facades\DB;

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
        abort_unless(auth()->user()->hasHamsAccess($roles), 403);
        $ids = request()->attributes->get('hamsCompanyIds', []);
        abort_unless(count($ids) === 1, 403);

        return (int) $ids[0];
    }

    /**
     * The property of a user whose role has this right (TI2-179), see User::HAMS_ROLE_RIGHTS.
     */
    private function propertyFor(string $right): int
    {
        abort_unless(auth()->user()->hamsCan($right), 403);

        return $this->propertyId();
    }

    /**
     * Property of a user who may manage assets: their role may, or they are Staff with their own "Manage assets" (assets.edit).
     */
    private function managedProperty(): int
    {
        abort_unless($this->canManageAssets(), 403);

        return $this->propertyId();
    }

    private function canManageAssets(): bool
    {
        $user = auth()->user();

        return $user->hamsCan('manage_assets') || ($user->hasHamsAccess(['staff']) && $user->hasAccess('assets.edit'));
    }

    /**
     * Writes a security log line when $id is a floor or room of another property (TI2-22 AC11).
     * The caller still answers "not found", so the response never confirms the record exists.
     */
    private function logOtherPropertyLocation(int $property, mixed $id): void
    {
        if (is_numeric($id) && DB::table('locations')->where('id', (int) $id)->whereNotNull('hams_type')
            ->where('company_id', '!=', $property)->exists()) {
            SecurityLog::blockedCrossPropertyRequest(request(), Location::class, [(int) $id]);
        }
    }
}
