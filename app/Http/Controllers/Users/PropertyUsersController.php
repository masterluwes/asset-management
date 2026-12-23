<?php

namespace App\Http\Controllers\Users;

use App\Enums\ActionType;
use App\Helpers\SecurityLog;
use App\Http\Controllers\Controller;
use App\Http\Controllers\HamsDepartmentController;
use App\Http\Requests\ChangePropertyUserDepartmentRequest;
use App\Http\Requests\ChangePropertyUserRoleRequest;
use App\Http\Requests\InvitePropertyUserRequest;
use App\Http\Requests\PropertyUserAccessRequest;
use App\Http\Requests\PropertyUserPermissionsRequest;
use App\Http\Traits\ManagesHamsAccounts;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * HAMS users and permissions screen: a Property Admin invites, sets the extra permissions of, and revokes
 * or restores the Staff and Maintenance Personnel of their own property. Nobody else is reachable here.
 */
class PropertyUsersController extends Controller
{
    use ManagesHamsAccounts;

    /** Group behind each role a Property Admin may give. */
    private const ROLE_GROUPS = ['staff' => 'Staff', 'maintenance' => 'Maintenance Personnel'];

    public function index(Request $request): View
    {
        $property = $this->property();
        $search = $this->searchText($request);
        $everyone = $this->people($property)->orderBy('first_name')->orderBy('last_name')->get()
            ->filter(fn (User $user) => $this->isManageable($user))->values();
        $users = $this->matching($everyone, $search);

        return view('hams.users.index', [
            // What each role can always do, then what it can do right now (TI2-179), shown under the role name.
            'roleRights' => collect(self::ROLE_GROUPS)->keys()->mapWithKeys(fn (string $role) => [$role => collect(User::hamsRoleRights($role))->filter()->keys()
                ->map(fn (string $right) => trans('hams/role-rights.rights.'.$right))->prepend(trans('hams.base_rights.'.$role))->join(', ')]),
            'property' => $property,
            'users' => $users,
            'total' => $everyone->count(),
            'search' => $search,
            'granted' => $users->mapWithKeys(fn (User $user) => [$user->id => $this->grantedPermissions($user)]),
            'department' => $this->ownDepartment($property),
            'departments' => HamsDepartmentController::choices($property->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(InvitePropertyUserRequest $request): RedirectResponse
    {
        $property = $this->property();
        // The ticked extra permissions go to everyone in the batch.
        $permissions = json_encode((object) $this->grants((array) $request->input('permissions', [])));
        $department = $this->ownDepartment($property);
        if ($department?->id === 0) {
            return redirect()->route('hams.users.index')->with('error', trans('hams.department_removed'));
        }

        return $this->inviteRows($request, 'hams.users.index', ['permissions' => $permissions], function (User $user, array $person) use ($property, $department): void {
            $user->companies()->sync([$property->id]);
            // A Property Admin with a department invites only into it (TI2-177); the request checked any other choice.
            $user->department_id = $department->id ?? ($person['department_id'] ?? null);
            $user->saveQuietly();
            $user->syncLegacyCompanyIdMirror();
            $user->groups()->attach(Group::firstOrCreate(['name' => self::ROLE_GROUPS[$person['role']]], ['permissions' => '{}'])->id);
        });
    }

    /**
     * Turns the fixed HAMS permissions on or off. Every other permission on the account is left as it is,
     * and the change applies on the person's next request because permissions are read on every request.
     */
    public function updatePermissions(PropertyUserPermissionsRequest $request, string $userId): RedirectResponse
    {
        $user = $this->person($userId);
        $old = $this->grantedPermissions($user);
        $new = array_values(array_intersect(array_keys(User::HAMS_PERMISSIONS), (array) $request->input('permissions', [])));
        $changes = [];

        if ($old !== $new) {
            $others = array_diff_key((array) $user->decodePermissions(), array_flip(User::HAMS_PERMISSIONS));
            $user->permissions = json_encode((object) ($others + $this->grants($new)));
            $user->saveQuietly();
            $changes['permissions'] = ['old' => $this->labels($old), 'new' => $this->labels($new)];
        }

        // Extra work (TI2-178): the other role's access through its own group, so the main role stays as it is.
        $extra = $user->hamsRole() === 'staff' ? 'maintenance' : 'staff';
        // Changed only when the form sends it and the box was really ticked or unticked, so an old open tab changes nothing.
        $hadExtra = $user->hamsExtraWork() !== null;
        $wantsExtra = $request->boolean('extra_work');
        if ($request->has('extra_work') && $wantsExtra !== $hadExtra && $wantsExtra !== $request->boolean('extra_work_was', $hadExtra)) {
            $group = Group::firstOrCreate(['name' => User::HAMS_EXTRA_WORK[$extra]], ['permissions' => '{}'])->id;
            $hadExtra ? $user->groups()->detach($group) : $user->groups()->attach($group);
            $labels = [trans('hams.no_extra_work'), trans('hams.extra_work_options.'.$extra)];
            $changes['extra_work'] = ['old' => $labels[(int) $hadExtra], 'new' => $labels[(int) ! $hadExtra]];
        }

        if ($changes) {
            $this->log($user, ActionType::PermissionsChanged, null, $changes);
        }

        return redirect()->route('hams.users.index')->with('success', trans('hams.permissions_saved', ['name' => $user->full_name]));
    }

    public function resend(string $userId): RedirectResponse
    {
        $user = $this->person($userId);

        if ($user->hamsStatus() !== 'invited') {
            return redirect()->route('hams.users.index')->with('error', trans('hams.invite_not_pending'));
        }

        // A new token replaces the old one, so the earlier link stops working.
        $this->sendInvite($user);

        return redirect()->route('hams.users.index')->with('success', trans('hams.invite_sent', ['email' => $user->email]));
    }

    public function revoke(PropertyUserAccessRequest $request, string $userId): RedirectResponse
    {
        $user = $this->person($userId);

        if (! $user->activated) {
            return redirect()->route('hams.users.index')->with('error', trans('hams.already_revoked'));
        }

        DB::transaction(fn () => $this->revokeAccount($user, $request->input('reason')));

        return redirect()->route('hams.users.index')->with('success', trans_choice('hams.revoked', 0, ['name' => $user->full_name]));
    }

    public function restore(PropertyUserAccessRequest $request, string $userId): RedirectResponse
    {
        $user = $this->person($userId);
        $this->restoreAccount($user, $request->input('reason'));

        return redirect()->route('hams.users.index')->with('success', trans('hams.restored', ['name' => $user->full_name]));
    }

    /**
     * Moves a person of this property between Staff and Maintenance Personnel (TI2-176). person() already keeps
     * every Property Admin, the signed-in one included, out of reach, so nobody changes their own role here.
     */
    public function changeRole(ChangePropertyUserRoleRequest $request, string $userId): RedirectResponse
    {
        $user = $this->person($userId);
        $role = $request->input('role');

        if ($user->hamsRole() === $role) {
            return redirect()->route('hams.users.index')->with('error', trans('hams.already_has_role', ['name' => $user->full_name, 'role' => trans('hams.roles.'.$role)]));
        }

        $extra = $user->hamsExtraWork();
        DB::transaction(fn () => $this->switchRole($user, $role, $request->input('reason')));

        return redirect()->route('hams.users.index')->with('success', $this->roleChangedMessage($user, $role, $extra));
    }

    /**
     * Moves a person to another department of the property, or to none (TI2-177). Only a Property Admin of the
     * whole property may: one with a department would otherwise move people out of reach into another team.
     */
    public function changeDepartment(ChangePropertyUserDepartmentRequest $request, string $userId): RedirectResponse
    {
        abort_if($this->ownDepartment($this->property()) !== null, 403);
        $user = $this->person($userId);
        $department = $request->filled('department_id') ? (int) $request->input('department_id') : null;

        DB::transaction(fn () => $this->moveToDepartment($user, $department));

        return redirect()->route('hams.users.index')->with('success', trans('hams.department_moved', [
            'name' => $user->full_name,
            'department' => $department ? DB::table('departments')->where('id', $department)->value('name') : trans('hams.no_department'),
        ]));
    }

    /**
     * The department the signed-in Property Admin manages, or null when they manage the whole property.
     * A department that was deleted or is not one of the property's gives id 0: nobody has it, so they reach
     * nobody until a Super Admin gives them a department again, never the whole property.
     */
    private function ownDepartment(Company $property): ?object
    {
        $id = auth()->user()->department_id;

        return $id ? (HamsDepartmentController::departments($property->id)->where('id', $id)->first(['id', 'name'])
            ?? (object) ['id' => 0, 'name' => trans('hams.removed_department')]) : null;
    }

    /**
     * The signed-in Property Admin's one property. The break-glass account passes the gate but has none.
     */
    private function property(): Company
    {
        $user = auth()->user();
        abort_unless($user->hamsRole() === 'property' && $user->companies->count() === 1, 403);

        return $user->companies->first();
    }

    /**
     * @return Builder<User>
     */
    private function people(Company $property): Builder
    {
        // A Property Admin with a department reaches only its people (TI2-177).
        return User::with(['groups', 'department'])->whereHas('companies', fn ($companies) => $companies->whereKey($property->id))
            ->when($this->ownDepartment($property), fn (Builder $users, object $department) => $users->where('department_id', $department->id));
    }

    /**
     * A Staff or Maintenance Personnel account of the Property Admin's own property, or a 404:
     * other properties' accounts and every Property Admin, the signed-in one included, are out of reach.
     */
    private function person(string $id): User
    {
        // find() and abort(): findOrFail() would be turned into a redirect to Snipe-IT's user list by the exception handler.
        $property = $this->property();
        $user = $this->people($property)->find($id);
        // TI2-22: an account of another property is a blocked cross-property request, still answered "not found".
        if ($user === null && DB::table('company_user')->where('user_id', (int) $id)->where('company_id', '!=', $property->id)->exists()
            && ! DB::table('company_user')->where('user_id', (int) $id)->where('company_id', $property->id)->exists()) {
            SecurityLog::blockedCrossPropertyRequest(request(), User::class, [(int) $id]);
        }
        abort_unless($user instanceof User && $this->isManageable($user), 404);

        return $user;
    }

    private function isManageable(User $user): bool
    {
        return ! $user->isSuperUser() && array_key_exists((string) $user->hamsRole(), self::ROLE_GROUPS);
    }

    /**
     * @return list<string>
     */
    private function grantedPermissions(User $user): array
    {
        $permissions = (array) $user->decodePermissions();

        return array_keys(array_filter(User::HAMS_PERMISSIONS, fn (string $key) => (int) ($permissions[$key] ?? 0) === 1));
    }

    /**
     * @param  list<string>  $permissions
     * @return array<string, string>
     */
    private function grants(array $permissions): array
    {
        return collect($permissions)->mapWithKeys(fn (string $permission) => [User::HAMS_PERMISSIONS[$permission] => '1'])->all();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function labels(array $permissions): string
    {
        return collect($permissions)->map(fn (string $permission) => trans('hams.permissions.'.$permission))->join(', ') ?: trans('hams.no_extra_permissions');
    }
}
