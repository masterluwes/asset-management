<?php

namespace App\Http\Controllers\Users;

use App\Enums\ActionType;
use App\Helpers\SecurityLog;
use App\Http\Controllers\Controller;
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
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * HAMS users and permissions screen: a Property Admin invites, sets the extra permissions of, and revokes
 * or restores the Staff and Maintenance Personnel of their own property. Nobody else is reachable here.
 */
class PropertyUsersController extends Controller
{
    use ManagesHamsAccounts;

    /** Group behind each role a Property Admin may give. */
    private const ROLE_GROUPS = ['staff' => 'Staff', 'maintenance' => 'Maintenance Personnel'];

    public function index(): View
    {
        $property = $this->property();
        $users = $this->people($property)->orderBy('first_name')->orderBy('last_name')->get()
            ->filter(fn (User $user) => $this->isManageable($user))->values();

        return view('hams.users.index', [
            'property' => $property,
            'users' => $users,
            'granted' => $users->mapWithKeys(fn (User $user) => [$user->id => $this->grantedPermissions($user)]),
        ]);
    }

    public function store(InvitePropertyUserRequest $request): RedirectResponse
    {
        $property = $this->property();

        $user = new User;
        $user->first_name = $request->input('first_name');
        $user->last_name = $request->input('last_name');
        $user->email = $request->input('email');
        $user->username = $request->input('email');
        $user->activated = 1;
        $user->created_by = auth()->id();
        // Nobody knows this password: the invitee chooses their own through the invite link.
        $user->password = $user->noPassword();
        $user->permissions = json_encode((object) $this->grants((array) $request->input('permissions', [])));

        try {
            // One transaction: if the invite email fails, no half-made account is left behind.
            $saved = DB::transaction(function () use ($user, $property, $request): bool {
                if (! $user->save()) {
                    return false;
                }

                $user->companies()->sync([$property->id]);
                $user->syncLegacyCompanyIdMirror();
                $user->groups()->attach(Group::firstOrCreate(['name' => self::ROLE_GROUPS[$request->input('role')]], ['permissions' => '{}'])->id);
                $this->sendInvite($user);

                return true;
            });
        } catch (TransportExceptionInterface $e) {
            report($e);

            return redirect()->back()->withInput()->with('error', trans('hams.invite_failed'));
        }

        if (! $saved) {
            return redirect()->back()->withInput()->withErrors($user->getErrors());
        }

        return redirect()->route('hams.users.index')->with('success', trans('hams.invite_sent', ['email' => $user->email]));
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

        if ($old !== $new) {
            $others = array_diff_key((array) $user->decodePermissions(), array_flip(User::HAMS_PERMISSIONS));
            $user->permissions = json_encode((object) ($others + $this->grants($new)));
            $user->saveQuietly();
            $this->log($user, ActionType::PermissionsChanged, null, ['permissions' => ['old' => $this->labels($old), 'new' => $this->labels($new)]]);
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
        return User::with('groups')->whereHas('companies', fn ($companies) => $companies->whereKey($property->id));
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
