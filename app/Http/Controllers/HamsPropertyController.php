<?php

namespace App\Http\Controllers;

use App\Models\CompanyableScope;
use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsInviteNotification;
use App\Rules\RealEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class HamsPropertyController extends Controller
{
    private function properties()
    {
        return DB::table('companies')->whereNotNull('property_code')->whereNull('deleted_at');
    }

    private function property(int $id, bool $lock = false)
    {
        $query = $this->properties()->where('id', $id);
        $property = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($property, 404);
        // The lock triggers exist only on MySQL, so the first user or asset (deleted ones too) is checked here as well.
        $property->property_code_locked = $property->property_code_locked
            || DB::table('company_user')->where('company_id', $id)->exists()
            || DB::table('assets')->where('company_id', $id)->exists();

        return $property;
    }

    public function index()
    {
        return view('hams.properties.index', [
            'properties' => $this->properties()
                ->when(in_array(request('status'), ['active', 'inactive'], true),
                    fn ($query) => $query->where('property_active', request('status') === 'active'))
                ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function create()
    {
        return view('hams.properties.create');
    }

    /** Every property, for the edit form's property picker. */
    private function choices()
    {
        return $this->properties()->orderBy('name')->orderBy('id')->get(['id', 'name', 'property_code']);
    }

    public function show(int $property)
    {
        $hotel = $this->property($property);
        // A Super Admin belongs to no property, so the company scope would hide every member.
        $users = User::withoutGlobalScope(CompanyableScope::class)->whereIn('users.id', DB::table('company_user')->where('company_id', $property)->select('user_id'))
            ->with('groups')->orderBy('username')->paginate(20, ['*'], 'members');
        $events = DB::table('hams_property_history')->where('company_id', $property)
            ->orderByDesc('id')->paginate(20, ['*'], 'history');

        // Name and email of the people the history is about, also when their account is gone from this property.
        $ids = $events->getCollection()->map(fn ($event) => json_decode((string) $event->new_value)->user_id ?? null)->filter()->unique();
        $people = DB::table('users')->whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'username', 'email'])->keyBy('id')
            ->map(fn ($user) => (trim($user->first_name.' '.$user->last_name) ?: $user->username).($user->email ? ' ('.$user->email.')' : ''));

        return view('hams.properties.show', compact('hotel', 'users', 'events', 'people') + ['choices' => $this->choices()]);
    }

    private function fields(Request $request, ?object $hotel): array
    {
        $request->merge([
            'name' => is_string($request->name) ? trim($request->name) : $request->name,
            'code' => is_string($request->code) ? strtoupper(trim($request->code)) : $request->code,
        ]);
        $unique = Rule::unique('companies', 'property_code');
        if ($hotel) {
            $unique->ignore($hotel->id);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'code' => ['bail', 'required', 'string', 'regex:/^[A-Z0-9-]{2,10}$/D', $unique],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
            'parent_id' => ['prohibited'],
        ], [
            'code.unique' => 'This code is already used.',
            'code.regex' => 'Use 2 to 10 letters, numbers or hyphens.',
        ]);
        if ($hotel && $hotel->property_code_locked && $hotel->property_code !== $data['code']) {
            throw ValidationException::withMessages(['code' => 'This property code is locked.']);
        }
        $active = isset($data['status']) ? $data['status'] === 'active' : (bool) ($hotel->property_active ?? true);
        if (! $active && (! $hotel || $hotel->property_active)) {
            $request->validate([
                'confirmation' => ['required', 'string', Rule::in([$hotel->property_code ?? $data['code']])],
                'reason' => ['required', 'string', 'max:1000'],
            ], ['confirmation.in' => 'Type the current property code to confirm.']);
        }

        return ['name' => $data['name'], 'property_code' => $data['code'], 'property_active' => $active];
    }

    public function save(Request $request, ?int $property = null)
    {
        try {
            $id = DB::transaction(function () use ($request, $property) {
                $hotel = $property !== null ? $this->property($property, true) : null;
                $values = $this->fields($request, $hotel);
                $old = $hotel ? ['name' => $hotel->name, 'property_code' => $hotel->property_code,
                    'property_active' => (bool) $hotel->property_active] : null;
                if ($hotel) {
                    if ($values === $old) {
                        return $property;
                    }
                    $id = $property;
                    $this->properties()->where('id', $id)->update($values + ['updated_at' => now()]);
                    $action = $old['property_active'] === $values['property_active']
                        ? 'Updated' : ($values['property_active'] ? 'Reactivated' : 'Switched off');
                } else {
                    $id = DB::table('companies')->insertGetId($values + [
                        'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $action = 'Created';
                }
                $this->record($id, $action, $old, $values, ! $values['property_active'] && ($old['property_active'] ?? true)
                    ? trim($request->reason) : null);

                return $id;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['code' => 'This code is already used.']);
        }

        return to_route('hams.properties.show', $id)->with('success', $property ? 'Property saved.' : 'Property created. Invite the first Property Admin below.');
    }

    public function revoke(Request $request, int $property, int $member)
    {
        $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $property, $member) {
            $this->property($property, true);
            $members = User::withoutGlobalScope(CompanyableScope::class)->whereIn('users.id', DB::table('company_user')->where('company_id', $property)->select('user_id'))
                ->with('groups')->lockForUpdate()->get()->keyBy('id');
            $target = $members->get($member);
            abort_unless($target && ! $target->isSuperUser(), 404);
            $ids = [$member];
            if ($target->hamsRole() === 'property') {
                // Only descendants in the same property belong to this administrator.
                for ($i = 0; $i < count($ids); $i++) {
                    foreach ($members->where('created_by', $ids[$i]) as $child) {
                        if (! $child->isSuperUser() && ! in_array($child->id, $ids, true)) {
                            $ids[] = $child->id;
                        }
                    }
                }
            }
            abort_if(DB::table('company_user')->whereIn('user_id', $ids)->where('company_id', '!=', $property)->exists(), 409);
            foreach ($ids as $id) {
                if (! $members[$id]->activated) {
                    continue;
                }
                DB::table('users')->where('id', $id)->update(['activated' => 0, 'remember_token' => null, 'updated_at' => now()]);
                $this->record($property, 'Access revoked', ['user_id' => $id, 'active' => true],
                    ['user_id' => $id, 'active' => false], trim($request->reason));
            }
        }, 3);

        return back()->with('success', 'Account access revoked.');
    }

    public function invite(Request $request, int $property)
    {
        // SQLite compares text case by case, so STAFF@ and staff@ would both pass the unique check.
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $input = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            // The email must reach a real person (TI2-174); bail keeps the DNS lookup off an address that already failed.
            'email' => ['bail', 'required', 'email', 'max:150', 'unique:users,email', 'unique:users,username', app(RealEmail::class)],
        ]);
        // The email is sent inside the transaction: if it fails, no half-made account is left behind.
        try {
            DB::transaction(function () use ($input, $property) {
                $hotel = $this->property($property, true);
                abort_unless($hotel->property_active, 409);
                $group = Group::firstOrCreate(['name' => 'Property Admin'], ['permissions' => '{}']);
                $user = new User;
                $user->first_name = $input['first_name'];
                $user->last_name = $input['last_name'] ?? '';
                $user->email = $user->username = $input['email'];
                $user->created_by = auth()->id();
                $user->password = Hash::make(Str::random(48));
                $user->activated = 1;
                $user->permissions = '{}';
                if (! $user->save()) {
                    throw ValidationException::withMessages(['email' => 'Could not create this account. Check the account details.']);
                }
                $user->groups()->attach($group->id);
                $user->companies()->attach($property);
                abort_if($user->fresh()->isSuperUser(), 409, 'The Property Admin group has incompatible permissions.');
                $this->record($property, 'Property Admin invited', null, ['user_id' => $user->id]);
                // Sent now, even with a real queue: a failed email must undo the account.
                $user->notifyNow(new HamsInviteNotification($user));
            });
        } catch (TransportExceptionInterface $e) {
            report($e);

            return back()->withInput()->with('error', trans('hams.invite_failed'));
        }

        return back()->with('success', trans('hams.invite_sent', ['email' => $input['email']]));
    }

    private function record(int $id, string $action, ?array $before, array $after, ?string $reason = null): void
    {
        DB::table('hams_property_history')->insert([
            'company_id' => $id, 'actor_id' => auth()->id(), 'actor_name' => auth()->user()->username,
            'role' => 'Super Admin', 'action' => $action,
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_value' => json_encode($after, JSON_THROW_ON_ERROR),
            'reason' => $reason, 'created_at' => now(),
        ]);
    }
}
