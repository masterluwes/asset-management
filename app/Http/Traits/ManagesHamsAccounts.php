<?php

namespace App\Http\Traits;

use App\Enums\ActionType;
use App\Http\Requests\InvitePeopleRequest;
use App\Models\Actionlog;
use App\Models\CompanyableScope;
use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsInviteNotification;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Invite, revoke, restore and history logging shared by the HAMS user screens
 * (Super Admin user access and Property Admin users and permissions).
 */
trait ManagesHamsAccounts
{
    /**
     * Invites every row the request found no problem with (TI2-175), each in its own transaction so a failed
     * email leaves no half-made account behind. Rows with a problem go back to the form with the reason.
     *
     * @param  array<string, mixed>  $attributes  set on every new account before it is saved
     * @param  Closure(User, array<string, mixed>): void  $grant  gives a saved account its property and role
     */
    private function inviteRows(InvitePeopleRequest $request, string $index, array $attributes, Closure $grant): RedirectResponse
    {
        $problems = $request->rowErrors();
        $people = (array) $request->input('people');
        $heldBack = fn (int|string $row): bool => $problems->has("people.$row") || $problems->has("people.$row.*");
        $sent = [];

        foreach ($people as $row => $person) {
            if ($heldBack($row)) {
                continue;
            }

            $user = new User;
            $user->first_name = $person['first_name'];
            $user->last_name = $person['last_name'] ?? null;
            $user->email = $person['email'];
            $user->username = $person['email'];
            $user->activated = 1;
            $user->created_by = auth()->id();
            // Nobody knows this password: the invitee chooses their own through the invite link.
            $user->password = $user->noPassword();
            foreach ($attributes as $attribute => $value) {
                $user->{$attribute} = $value;
            }

            try {
                $saved = DB::transaction(function () use ($user, $person, $grant): bool {
                    if (! $user->save()) {
                        return false;
                    }
                    $grant($user, $person);
                    $this->sendInvite($user);

                    return true;
                });
            } catch (Throwable $e) {
                // Any failure holds back only this person: the transaction left nothing of them behind.
                report($e);
                $problems->add("people.$row.email", trans($e instanceof TransportExceptionInterface ? 'hams.invite_failed' : 'hams.invite_row_failed'));

                continue;
            }

            if (! $saved) {
                foreach ($user->getErrors()->messages() as $field => $messages) {
                    foreach ($messages as $message) {
                        $problems->add("people.$row.$field", $message);
                    }
                }

                continue;
            }
            $sent[] = $user->email;
        }

        $response = redirect()->route($index);
        if ($sent !== []) {
            $response->with('success', trans_choice('hams.invites_sent', count($sent), ['emails' => implode(', ', $sent)]));
        }
        if ($problems->isEmpty()) {
            return $response;
        }

        $kept = array_filter($people, $heldBack, ARRAY_FILTER_USE_KEY);
        $positions = array_flip(array_keys($people));
        $notSent = collect($kept)->map(fn ($person, int|string $row) => trans('hams.not_sent_person', [
            'person' => is_string($person['email'] ?? null) && $person['email'] !== '' ? $person['email'] : trans('hams.person_number', ['number' => $positions[$row] + 1]),
            'reason' => $problems->first("people.$row.*") ?: $problems->first("people.$row"),
        ]));

        return $response->withInput($request->except(['_token', 'people']) + ['people' => $kept])
            ->withErrors($problems)
            ->with('error', trans_choice('hams.invites_not_sent', count($kept), ['people' => $notSent->join('; ')]));
    }

    /**
     * Gives the account one HAMS role in place of its old one and logs both for the history (TI2-176).
     * Any other Snipe-IT group stays. Call inside a transaction with the checks that allowed the change.
     */
    private function switchRole(User $user, string $role, string $reason): void
    {
        $groups = ['property' => 'Property Admin', 'staff' => 'Staff', 'maintenance' => 'Maintenance Personnel'];
        $oldRole = $user->hamsRole() ? trans('hams.roles.'.$user->hamsRole()) : trans('hams.no_role');
        $changes = ['role' => ['old' => $oldRole, 'new' => trans('hams.roles.'.$role)]];
        // Extra work (TI2-178) ends with the old role: it would be the new role itself, or not fit it.
        if ($user->hamsExtraWork()) {
            $changes['extra_work'] = ['old' => trans('hams.extra_work_options.'.$user->hamsExtraWork()), 'new' => trans('hams.no_extra_work')];
        }

        $user->groups()->detach(Group::whereIn('name', $groups)->orWhereIn('name', User::HAMS_EXTRA_WORK)->pluck('id'));
        $user->groups()->attach(Group::firstOrCreate(['name' => $groups[$role]], ['permissions' => '{}'])->id);
        $this->log($user, ActionType::RoleChanged, $reason, $changes);
    }

    /**
     * Says the new role, and that the extra work the person had before the change (TI2-178) ended with the old one.
     */
    private function roleChangedMessage(User $user, string $role, ?string $extra): string
    {
        $message = trans('hams.role_changed', ['name' => $user->full_name, 'role' => trans('hams.roles.'.$role)]);

        return $extra ? $message.' '.trans('hams.extra_work_ends', ['extra' => trans('hams.extra_work_options.'.$extra)]) : $message;
    }

    /**
     * Puts the account in a department of its property, or in none, and logs it for the history (TI2-177).
     * The caller checks the department belongs to the property; saved quietly like the other access changes.
     */
    private function moveToDepartment(User $user, ?int $department): void
    {
        $current = $user->department_id ? (int) $user->department_id : null;
        if ($current === $department) {
            return;
        }
        $name = fn (?int $id): string => $id ? (string) DB::table('departments')->where('id', $id)->value('name') : trans('hams.no_department');
        $old = $name($current);

        $user->department_id = $department;
        $user->saveQuietly();
        $this->log($user, ActionType::DepartmentChanged, null, ['department' => ['old' => $old, 'new' => $name($department)]]);
    }

    /**
     * What was typed in the search box of a people list (TI2-190); a crafted request can send it as a list.
     */
    private function searchText(Request $request): string
    {
        return is_string($request->query('q')) ? Str::limit(Str::squish($request->query('q')), 100, '') : '';
    }

    /**
     * The people whose name or email has the searched text. Capital letters and accents don't matter: "pena" finds Peña.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, User>
     */
    private function matching(Collection $people, string $search): Collection
    {
        $plain = fn (string $text): string => Str::lower(Str::ascii(Str::squish($text)));

        return $search === '' ? $people
            : $people->filter(fn (User $user) => str_contains($plain($user->full_name.' '.$user->email), $plain($search)))->values();
    }

    private function sendInvite(User $user): void
    {
        // Sent now, even with a real queue: a failed email must undo the account in the caller's transaction.
        $user->notifyNow(new HamsInviteNotification($user));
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
        // The account's property, so the HAMS history can scope the entry (HamsActionlogObserver adds the role).
        // Read without property isolation: a Super Admin belongs to no property and would otherwise see none.
        $propertyIds = $user->companies()->withoutGlobalScope(CompanyableScope::class)->pluck('companies.id');
        $log->company_id = $propertyIds->count() === 1 ? $propertyIds->first() : null;
        $log->note = $reason;
        $log->log_meta = $changes ? json_encode($changes) : null;
        $log->logaction($type);
    }
}
