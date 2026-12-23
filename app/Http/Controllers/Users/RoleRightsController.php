<?php

namespace App\Http\Controllers\Users;

use App\Enums\ActionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeRoleRightsRequest;
use App\Models\Actionlog;
use App\Models\Group;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What each HAMS role can do, for the Super Admin (TI2-179): tick or untick, review what changes and for how many
 * people, then save with a reason. It applies to every property, on each person's next action.
 */
class RoleRightsController extends Controller
{
    public function index(Request $request): View
    {
        return view('hams.access.role-rights', [
            // Coming back from the review page keeps the ticks.
            'rights' => $this->chosen($request, $this->current()),
        ]);
    }

    public function review(ChangeRoleRightsRequest $request): View|RedirectResponse
    {
        $current = $this->current();
        $chosen = $this->chosen($request, $current);
        $changes = $this->changes($current, $chosen);
        if ($changes === []) {
            return to_route('hams.access.rights.index')->with('error', trans('hams/role-rights.no_changes'));
        }

        return view('hams.access.role-rights-review', [
            'changes' => $changes,
            'people' => collect($changes)->keys()->mapWithKeys(fn (string $role) => [$role => $this->people($role)])->all(),
            'chosen' => $this->ticks($chosen),
            'version' => $this->version($current),
        ]);
    }

    public function update(ChangeRoleRightsRequest $request): RedirectResponse
    {
        $changes = DB::transaction(function () use ($request): ?array {
            Group::whereIn('name', array_values(User::HAMS_ROLE_GROUPS))->lockForUpdate()->get();
            $current = $this->current();
            // Someone else saved after this review was opened: what was confirmed is no longer what would change.
            if ($request->input('version') !== $this->version($current)) {
                return null;
            }
            $chosen = $this->chosen($request, $current);
            $changes = $this->changes($current, $chosen);
            foreach (array_keys($changes) as $role) {
                $this->save($role, $current[$role], $chosen[$role], $request->input('reason'));
            }

            return $changes;
        });

        if ($changes === null) {
            // Back to the review, with the ticks and the reason kept, so it shows what would change now.
            return to_route('hams.access.rights.review', ['rights' => $this->ticks($this->chosen($request, $this->current()))])
                ->withInput($request->only('reason'))->with('error', trans('hams/role-rights.changed_meanwhile'));
        }

        return to_route('hams.access.rights.index')->with('success', trans('hams/role-rights.saved', [
            'roles' => collect($changes)->keys()->map(fn (string $role) => trans('hams.roles.'.$role))->join(', ', ' '.trans('general.and').' '),
        ]));
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function current(): array
    {
        return collect(User::HAMS_ROLE_RIGHTS)->keys()->mapWithKeys(fn (string $role) => [$role => User::hamsRoleRights($role)])->all();
    }

    /**
     * The ticks of the form; a role it did not send stays as it is.
     *
     * @param  array<string, array<string, bool>>  $current
     * @return array<string, array<string, bool>>
     */
    private function chosen(Request $request, array $current): array
    {
        $sent = (array) $request->input('rights');

        return collect($current)->map(fn (array $rights, string $role) => is_array($sent[$role] ?? null)
            ? collect($rights)->keys()->mapWithKeys(fn (string $right) => [$right => in_array($right, $sent[$role], true)])->all()
            : $rights)->all();
    }

    /**
     * The ticks as the form sends them; the empty value keeps a role with every box unticked.
     *
     * @param  array<string, array<string, bool>>  $chosen
     * @return array<string, list<string>>
     */
    private function ticks(array $chosen): array
    {
        return array_map(fn (array $rights) => ['', ...array_keys(array_filter($rights))], $chosen);
    }

    /**
     * @param  array<string, array<string, bool>>  $current
     * @param  array<string, array<string, bool>>  $chosen
     * @return array<string, array{on: list<string>, off: list<string>}>
     */
    private function changes(array $current, array $chosen): array
    {
        return collect($current)->map(fn (array $rights, string $role) => [
            'on' => array_keys(array_filter($rights, fn (bool $on, string $right) => ! $on && $chosen[$role][$right], ARRAY_FILTER_USE_BOTH)),
            'off' => array_keys(array_filter($rights, fn (bool $on, string $right) => $on && ! $chosen[$role][$right], ARRAY_FILTER_USE_BOTH)),
        ])->filter(fn (array $change) => $change['on'] || $change['off'])->all();
    }

    /**
     * @param  array<string, array<string, bool>>  $rights
     */
    private function version(array $rights): string
    {
        return md5((string) json_encode($rights));
    }

    /**
     * Active people the role's rights reach, by their main role or as extra work (TI2-178).
     */
    private function people(string $role): int
    {
        return DB::table('users')->where('activated', 1)->whereNull('deleted_at')
            ->whereIn('id', DB::table('users_groups')->join('permission_groups', 'permission_groups.id', '=', 'users_groups.group_id')
                ->whereIn('permission_groups.name', array_filter([User::HAMS_ROLE_GROUPS[$role], User::HAMS_EXTRA_WORK[$role] ?? null]))
                ->select('users_groups.user_id'))
            ->count();
    }

    /**
     * Keeps the rights on the role's permission group, next to anything else there, and logs the change for the history.
     *
     * @param  array<string, bool>  $old
     * @param  array<string, bool>  $new
     */
    private function save(string $role, array $old, array $new, string $reason): void
    {
        $group = Group::firstOrCreate(['name' => User::HAMS_ROLE_GROUPS[$role]], ['permissions' => '{}']);
        $permissions = (array) json_decode((string) $group->permissions, true);
        foreach ($new as $right => $on) {
            $permissions['hams.role.'.$right] = (int) $on;
        }
        $group->permissions = json_encode($permissions);
        $group->saveOrFail();

        $labels = fn (array $rights) => collect($rights)->filter()->keys()
            ->map(fn (string $right) => trans('hams/role-rights.rights.'.$right))->join(', ') ?: trans('hams/role-rights.none');
        $log = new Actionlog;
        $log->item_type = Group::class;
        $log->item_id = $group->id;
        $log->created_by = auth()->id();
        $log->note = $reason;
        $log->log_meta = json_encode(['permissions' => ['old' => $labels($old), 'new' => $labels($new)]]);
        $log->logaction(ActionType::RoleRightsChanged);
    }
}
