<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

/**
 * HAMS (TI2-69): lists shared by every property (asset models, categories, manufacturers,
 * status labels) can be picked by everyone but changed only by the Super Admin while
 * property isolation is on. The Super Admin is let through earlier, by Gate::before().
 */
abstract class SharedListPolicy extends SnipePermissionsPolicy
{
    private const SUPER_ADMIN_ONLY_ABILITIES = ['create', 'clone', 'update', 'manage', 'manageFiles', 'delete', 'restore'];

    public function before(User $user, $ability, $item)
    {
        // The HAMS Super Admin role is a permission group, not a superuser, so Gate::before() does not let it through.
        if ($user->hamsRole() === 'system' && in_array($ability, self::SUPER_ADMIN_ONLY_ABILITIES, true)) {
            return true;
        }

        if (Company::isFullMultipleCompanySupportEnabled() && in_array($ability, self::SUPER_ADMIN_ONLY_ABILITIES, true)) {
            return false;
        }

        return parent::before($user, $ability, $item);
    }
}
