<?php

namespace App\Http\Controllers\Users;

use App\Enums\ActionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccountAccessRequest;
use App\Http\Requests\InvitePropertyAdminRequest;
use App\Models\Actionlog;
use App\Models\Company;
use App\Models\CompanyableScope;
use App\Models\Group;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * HAMS Super Admin user access screen (also open to the break-glass system account): every property's accounts (never the property's
 * assets, rooms, inspections or repairs), Property Admin invites, and revoking or restoring access.
 */
class PropertyAccessController extends Controller
{
    /** Group behind each role the invite form can assign. */
    private const ROLE_GROUPS = ['property' => 'Property Admin', 'system' => 'Super Admin'];

    public function index(Request $request): View
    {
        // shortcut: filters run on the loaded collection; move them into the query if accounts reach the thousands.
        $users = $this->accounts()->orderBy('first_name')->orderBy('last_name')->get();

        $properties = Company::withoutGlobalScope(CompanyableScope::class)->orderBy('name')->get()->map(fn (Company $company) => [
            'company' => $company,
            'admins' => $this->activePropertyAdmins($users, $company->id)->count(),
        ]);

        $filters = $request->only(['company_id', 'role', 'status']);

        $shown = $users
            ->when($request->filled('company_id'), fn (Collection $list) => $list->filter(fn (User $user) => $user->companies->contains('id', (int) $request->input('company_id'))))
            ->when($request->filled('role'), fn (Collection $list) => $list->filter(fn (User $user) => $user->hamsRole() === $request->input('role')))
            ->when($request->filled('status'), fn (Collection $list) => $list->filter(fn (User $user) => $user->hamsStatus() === $request->input('status')));

        return view('hams.access.index', ['users' => $shown, 'properties' => $properties, 'filters' => $filters]);
    }

    public function store(InvitePropertyAdminRequest $request): RedirectResponse
    {
        $role = $request->input('role', 'property');

        // Only the break-glass system account may create Super Admins; nobody can grant a role above their own.
        abort_if($role === 'system' && ! auth()->user()->isSuperUser(), 403);

        $user = new User;
        $user->first_name = $request->input('first_name');
        $user->last_name = $request->input('last_name');
        $user->email = $request->input('email');
        $user->username = $request->input('email');
        $user->activated = 1;
        $user->created_by = auth()->id();
        // Nobody knows this password: the invitee chooses their own through the invite link.
        $user->password = bcrypt(Str::random(64));

        if (! $user->save()) {
            return redirect()->back()->withInput()->withErrors($user->getErrors());
        }

        // Super Admins work across all properties, so only a Property Admin gets one.
        if ($role === 'property') {
            $user->companies()->sync([$request->integer('company_id')]);
            $user->syncLegacyCompanyIdMirror();
        }
        $user->groups()->attach(Group::firstOrCreate(['name' => self::ROLE_GROUPS[$role]], ['permissions' => '{}'])->id);
        $this->sendInvite($user);

        return redirect()->route('hams.access.index')->with('success', trans('hams.invite_sent', ['email' => $user->email]));
    }

    public function resend(string $userId): RedirectResponse
    {
        $user = $this->account($userId);

        if ($user->hamsStatus() !== 'invited') {
            return redirect()->route('hams.access.index')->with('error', trans('hams.invite_not_pending'));
        }

        // A new token replaces the old one, so the earlier link stops working.
        $this->sendInvite($user);

        return redirect()->route('hams.access.index')->with('success', trans('hams.invite_sent', ['email' => $user->email]));
    }

    public function confirmRevoke(string $userId): View|RedirectResponse
    {
        $user = $this->account($userId);

        if ($error = $this->revokeRefusal($user)) {
            return redirect()->route('hams.access.index')->with('error', $error);
        }

        $colleagues = $this->colleagues($user);

        return view('hams.access.revoke', [
            'user' => $user,
            'colleagues' => $colleagues,
            'lastPropertyAdmin' => $user->hamsRole() === 'property' && $colleagues->every(fn (User $colleague) => $colleague->hamsRole() !== 'property'),
        ]);
    }

    public function revoke(AccountAccessRequest $request, string $userId): RedirectResponse
    {
        $user = $this->account($userId);

        $alsoRevoke = $this->colleagues($user)->whereIn('id', array_map('intval', (array) $request->input('also_revoke', [])));

        // The refusal checks run inside the transaction so the last-Super-Admin check holds its row locks.
        $error = DB::transaction(function () use ($user, $alsoRevoke, $request) {
            if ($error = $this->revokeRefusal($user)) {
                return $error;
            }

            foreach (collect([$user])->merge($alsoRevoke) as $account) {
                $account->activated = 0;
                // Restoring the account later must not bring back a remembered sign-in or an old API token.
                $account->remember_token = null;
                $account->saveQuietly();
                $account->tokens()->update(['revoked' => true]);
                $account->forgetPasswordLinks();
                $this->log($account, ActionType::AccessRevoked, $request->input('reason'));
            }

            return null;
        });

        if ($error) {
            return redirect()->route('hams.access.index')->with('error', $error);
        }

        return redirect()->route('hams.access.index')->with('success', trans_choice('hams.revoked', $alsoRevoke->count(), ['name' => $user->full_name, 'count' => $alsoRevoke->count()]));
    }

    public function restore(AccountAccessRequest $request, string $userId): RedirectResponse
    {
        $user = $this->account($userId);

        if (! $user->activated) {
            $user->activated = 1;
            $user->saveQuietly();
            $this->log($user, ActionType::AccessRestored, $request->input('reason'));
        }

        return redirect()->route('hams.access.index')->with('success', trans('hams.restored', ['name' => $user->full_name]));
    }

    /**
     * Gives an existing account the Property Admin role, the only role a Super Admin may assign.
     * No role is read from the request, so a crafted request cannot ask for any other.
     */
    public function assignPropertyAdmin(AccountAccessRequest $request, string $userId): RedirectResponse
    {
        $user = $this->account($userId);

        if ($error = $this->roleChangeRefusal($user)) {
            return redirect()->route('hams.access.index')->with('error', $error);
        }

        $oldRole = $user->hamsRole() ? trans('hams.roles.'.$user->hamsRole()) : trans('hams.no_role');

        DB::transaction(function () use ($user, $request, $oldRole) {
            // One HAMS role per account: drop the old role group, keep any other Snipe-IT groups.
            $user->groups()->detach(Group::whereIn('name', ['Staff', 'Maintenance Personnel'])->pluck('id'));
            $user->groups()->attach(Group::firstOrCreate(['name' => self::ROLE_GROUPS['property']], ['permissions' => '{}'])->id);
            $this->log($user, ActionType::RoleChanged, $request->input('reason'), ['role' => ['old' => $oldRole, 'new' => trans('hams.roles.property')]]);
        });

        return redirect()->route('hams.access.index')->with('success', trans('hams.role_changed', ['name' => $user->full_name]));
    }

    /**
     * Why this account cannot be made a Property Admin, or null when it can.
     */
    private function roleChangeRefusal(User $user): ?string
    {
        return match (true) {
            $user->id === auth()->id() => trans('hams.cannot_change_own_role'),
            $user->isSuperUser() || $user->hamsRole() === 'system' => trans('hams.cannot_change_super_admin'),
            $user->hamsRole() === 'property' => trans('hams.already_property_admin'),
            $user->companies->isEmpty() => trans('hams.needs_property'),
            default => null,
        };
    }

    /**
     * Why this account cannot be revoked, or null when it can.
     */
    private function revokeRefusal(User $user): ?string
    {
        if ($user->id === auth()->id()) {
            return trans('hams.cannot_revoke_self');
        }

        if (! $user->activated) {
            return trans('hams.already_revoked');
        }

        if ($user->isSuperUser()) {
            return trans('hams.cannot_revoke_break_glass');
        }

        if ($user->hamsRole() === 'system' && ! $this->hasAnotherActiveSuperAdmin($user)) {
            return trans('hams.last_super_admin');
        }

        return null;
    }

    /**
     * The break-glass account may revoke Super Admins, so the last active one is protected.
     */
    private function hasAnotherActiveSuperAdmin(User $user): bool
    {
        // Locks every active Super Admin, this one included, so two Super Admins revoking each other wait on the
        // same rows and the second one sees the first revoke.
        return $this->accounts()->where('activated', 1)
            ->whereHas('groups', fn ($groups) => $groups->where('name', self::ROLE_GROUPS['system']))
            ->lockForUpdate()
            ->get()
            ->contains(fn (User $other) => $other->id !== $user->id && $other->hamsRole() === 'system');
    }

    /**
     * Active users sharing a property with this Property Admin, never a Super Admin or the signed-in user.
     *
     * @return Collection<int, User>
     */
    private function colleagues(User $user): Collection
    {
        $propertyIds = $user->companies->pluck('id');

        if ($user->hamsRole() !== 'property' || $propertyIds->isEmpty()) {
            return collect();
        }

        return $this->accounts()->where('activated', 1)
            ->whereHas('companies', fn ($companies) => $companies->withoutGlobalScope(CompanyableScope::class)->whereIn('companies.id', $propertyIds))
            ->whereKeyNot([$user->id, auth()->id()])->orderBy('first_name')->get()
            ->reject(fn (User $colleague) => $colleague->isSuperUser() || $colleague->hamsRole() === 'system')->values();
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function activePropertyAdmins(Collection $users, int $companyId): Collection
    {
        return $users->filter(fn (User $user) => $user->companies->contains('id', $companyId) && $user->activated && $user->hamsRole() === 'property');
    }

    /**
     * Accounts of every property with their properties and groups. Property isolation would otherwise show a
     * Super Admin, who belongs to no property, only the accounts without one.
     *
     * @return Builder<User>
     */
    private function accounts(): Builder
    {
        return User::withoutGlobalScope(CompanyableScope::class)
            ->with(['companies' => fn ($companies) => $companies->withoutGlobalScope(CompanyableScope::class), 'groups']);
    }

    private function account(string $id): User
    {
        return $this->accounts()->findOrFail($id);
    }

    private function sendInvite(User $user): void
    {
        $user->notify(new WelcomeNotification($user));
        $this->log($user, ActionType::Invited);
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
        $log->note = $reason;
        $log->log_meta = $changes ? json_encode($changes) : null;
        $log->logaction($type);
    }
}
