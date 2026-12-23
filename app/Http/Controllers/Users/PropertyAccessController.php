<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountAccessRequest;
use App\Http\Requests\ChangeAccountDepartmentRequest;
use App\Http\Requests\ChangeAccountRoleRequest;
use App\Http\Requests\InvitePropertyAdminRequest;
use App\Http\Traits\ManagesHamsAccounts;
use App\Models\Company;
use App\Models\CompanyableScope;
use App\Models\Group;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * HAMS Super Admin user access screen (also open to the break-glass system account): every property's accounts (never the property's
 * assets, rooms, inspections or repairs), Property Admin invites, and revoking or restoring access.
 */
class PropertyAccessController extends Controller
{
    use ManagesHamsAccounts;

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
        $search = $this->searchText($request);

        $shown = $this->matching($users, $search)
            ->when($request->filled('company_id'), fn (Collection $list) => $list->filter(fn (User $user) => $user->companies->contains('id', (int) $request->input('company_id'))))
            ->when($request->filled('role'), fn (Collection $list) => $list->filter(fn (User $user) => $user->hamsRole() === $request->input('role')))
            ->when($request->filled('status'), fn (Collection $list) => $list->filter(fn (User $user) => $user->hamsStatus() === $request->input('status')));

        // Active HAMS departments of every property, for the invite rows and each account's department (TI2-177).
        $departments = DB::table('departments')->join('companies', 'companies.id', '=', 'departments.company_id')
            ->whereNotNull('departments.hams_code')->where('departments.hams_active', true)->whereNull('departments.deleted_at')
            ->orderBy('companies.name')->orderBy('departments.name')
            ->get(['departments.id', 'departments.name', 'departments.company_id', 'companies.name as property']);

        return view('hams.access.index', ['users' => $shown, 'properties' => $properties, 'filters' => $filters, 'search' => $search, 'departments' => $departments]);
    }

    public function store(InvitePropertyAdminRequest $request): RedirectResponse
    {
        // Only the break-glass system account may create Super Admins; nobody can grant a role above their own.
        $asksForSuperAdmin = collect((array) $request->input('people'))->contains(fn ($person) => data_get($person, 'role') === 'system');
        abort_if($asksForSuperAdmin && ! auth()->user()->isSuperUser(), 403);

        return $this->inviteRows($request, 'hams.access.index', [], function (User $user, array $person): void {
            $role = $person['role'] ?? 'property';
            // Super Admins work across all properties, so only a Property Admin gets one.
            if ($role === 'property') {
                $user->companies()->sync([(int) $person['company_id']]);
                $user->syncLegacyCompanyIdMirror();
                // Optional (TI2-177); the request checked it belongs to this property.
                $user->department_id = $person['department_id'] ?? null;
                $user->saveQuietly();
            }
            $user->groups()->attach(Group::firstOrCreate(['name' => self::ROLE_GROUPS[$role]], ['permissions' => '{}'])->id);
        });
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
                $this->revokeAccount($account, $request->input('reason'));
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
        $this->restoreAccount($user, $request->input('reason'));

        return redirect()->route('hams.access.index')->with('success', trans('hams.restored', ['name' => $user->full_name]));
    }

    /**
     * Moves an account up to Property Admin or down to Staff (TI2-176), the only roles a Super Admin may give.
     */
    public function changeRole(ChangeAccountRoleRequest $request, string $userId): RedirectResponse
    {
        $user = $this->account($userId);
        $role = $request->input('role');
        $extra = $user->hamsExtraWork();

        // The checks run inside the transaction so the last-Property-Admin check holds its row locks.
        $error = DB::transaction(function () use ($user, $role, $request) {
            if ($error = $this->roleChangeRefusal($user, $role)) {
                return $error;
            }
            $this->switchRole($user, $role, $request->input('reason'));

            return null;
        });

        if ($error) {
            return redirect()->route('hams.access.index')->with('error', $error);
        }

        return redirect()->route('hams.access.index')->with('success', $this->roleChangedMessage($user, $role, $extra));
    }

    /**
     * Sets the department of an account of one property, or none (TI2-177). A Property Admin with a department
     * then manages only that department's people; without one, the whole property.
     */
    public function changeDepartment(ChangeAccountDepartmentRequest $request, string $userId): RedirectResponse
    {
        $user = $this->account($userId);

        if ($user->isSuperUser() || $user->hamsRole() === 'system' || $user->companies->count() !== 1) {
            return redirect()->route('hams.access.index')->with('error', trans('hams.department_needs_property'));
        }

        $department = $request->filled('department_id') ? (int) $request->input('department_id') : null;
        DB::transaction(fn () => $this->moveToDepartment($user, $department));

        return redirect()->route('hams.access.index')->with('success', trans('hams.department_moved', [
            'name' => $user->full_name,
            'department' => $department ? DB::table('departments')->where('id', $department)->value('name') : trans('hams.no_department'),
        ]));
    }

    /**
     * Why this account cannot get this role, or null when it can.
     */
    private function roleChangeRefusal(User $user, string $role): ?string
    {
        return match (true) {
            $user->id === auth()->id() => trans('hams.cannot_change_own_role'),
            $user->isSuperUser() || $user->hamsRole() === 'system' => trans('hams.cannot_change_super_admin'),
            $user->hamsRole() === $role => trans('hams.already_has_role', ['name' => $user->full_name, 'role' => trans('hams.roles.'.$role)]),
            $role === 'staff' && $user->hamsRole() !== 'property' => trans('hams.only_property_admin_moves_down'),
            $user->companies->isEmpty() => trans('hams.needs_property'),
            $role === 'staff' && $this->isLastPropertyAdmin($user) => trans('hams.last_property_admin', ['name' => $user->full_name]),
            default => null,
        };
    }

    /**
     * Whether moving this active Property Admin down would leave one of their properties without an active one.
     */
    private function isLastPropertyAdmin(User $user): bool
    {
        if (! $user->activated) {
            return false;
        }

        // Locks the properties' active Property Admins, so two Super Admins moving down the last two wait on the
        // same rows and the second one sees the first change.
        $admins = $this->accounts()->where('activated', 1)
            ->whereHas('groups', fn ($groups) => $groups->where('name', self::ROLE_GROUPS['property']))
            ->whereHas('companies', fn ($companies) => $companies->withoutGlobalScope(CompanyableScope::class)->whereIn('companies.id', $user->companies->pluck('id')))
            ->lockForUpdate()
            ->get();

        return $user->companies->contains(fn (Company $property) => $admins->every(
            fn (User $admin) => $admin->id === $user->id || ! $admin->companies->contains('id', $property->id)
        ));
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
            ->with(['companies' => fn ($companies) => $companies->withoutGlobalScope(CompanyableScope::class), 'groups',
                'department' => fn ($department) => $department->withoutGlobalScope(CompanyableScope::class)]);
    }

    private function account(string $id): User
    {
        // abort(404), not findOrFail(): the exception handler would redirect to Snipe-IT's user list instead.
        return $this->accounts()->find($id) ?? abort(404);
    }
}
