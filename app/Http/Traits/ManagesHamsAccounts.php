<?php

namespace App\Http\Traits;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\User;
use App\Notifications\WelcomeNotification;

/**
 * Invite, revoke, restore and history logging shared by the HAMS user screens
 * (Super Admin user access and Property Admin users and permissions).
 */
trait ManagesHamsAccounts
{
    private function sendInvite(User $user): void
    {
        $user->notify(new WelcomeNotification($user));
        $this->log($user, ActionType::Invited);
    }

    /**
     * Blocks sign-in at once; open sessions end on their next request (CheckUserIsActivated).
     * Call inside a transaction when revoking several accounts together.
     */
    private function revokeAccount(User $account, string $reason): void
    {
        $account->activated = 0;
        // Restoring the account later must not bring back a remembered sign-in or an old API token.
        $account->remember_token = null;
        $account->saveQuietly();
        $account->tokens()->update(['revoked' => true]);
        $account->forgetPasswordLinks();
        $this->log($account, ActionType::AccessRevoked, $reason);
    }

    private function restoreAccount(User $account, string $reason): void
    {
        if (! $account->activated) {
            $account->activated = 1;
            $account->saveQuietly();
            $this->log($account, ActionType::AccessRestored, $reason);
        }
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    private function log(User $user, ActionType $type, ?string $reason = null, array $changes = []): void
    {
        $log = new Actionlog;
        $log->item_type = User::class;
        $log->item_id = $user->id;
        $log->target_type = User::class;
        $log->target_id = $user->id;
        $log->created_by = auth()->id();
        // The role at the time, and the account's property, so the HAMS history can show and scope the entry.
        $log->hams_role = auth()->user()?->hamsRole() ? trans('general.hams_roles.'.auth()->user()->hamsRole()) : null;
        $log->company_id = $user->companies()->count() === 1 ? $user->companies()->value('companies.id') : null;
        $log->note = $reason;
        $log->log_meta = $changes ? json_encode($changes) : null;
        $log->logaction($type);
    }
}
