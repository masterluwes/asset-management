<?php

namespace App\Http\Controllers;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\HamsEmailChangedNotification;
use App\Notifications\HamsPasswordChangedNotification;
use App\Notifications\HamsVerifyNewEmailNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Passport\Passport;

/**
 * My profile for every HAMS account (TI2-23, FR-32): name and mobile, password, email and signed-in devices.
 * Role, property and permissions are never read from the request.
 */
class HamsAccountController extends Controller
{
    /** How long the link sent to a new email address stays valid. */
    private const EMAIL_LINK_HOURS = 24;

    /** Links to a new email address one account may send per hour. */
    private const EMAIL_LINKS_PER_HOUR = 6;

    public function show(Request $request): View
    {
        $user = $this->account($request);

        return view('hams.account.show', [
            'user' => $user,
            'role' => trans('general.hams_roles.'.$user->hamsRole()),
            'property' => DB::table('company_user')->join('companies', 'companies.id', '=', 'company_user.company_id')
                ->where('company_user.user_id', $user->id)->whereNotNull('companies.property_code')
                ->first(['companies.name', 'companies.property_code']),
            'devices' => $this->devices($request),
            'databaseSessions' => config('session.driver') === 'database',
        ]);
    }

    /**
     * Name and mobile only; anything else in the request (role, groups, company, permissions, email) is ignored.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        $request->merge(array_map(fn ($value) => is_string($value) ? trim($value) : $value,
            $request->only('first_name', 'last_name', 'mobile')));
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:191'],
            'last_name' => ['nullable', 'string', 'max:191'],
            'mobile' => ['nullable', 'string', 'max:35', 'regex:/^[0-9+()\-. ]*$/'],
        ]);
        $data = ['first_name' => $data['first_name'], 'last_name' => ($data['last_name'] ?? null) ?: null,
            'mobile' => ($data['mobile'] ?? null) ?: null];

        $changes = collect($data)->filter(fn ($value, $field) => $user->{$field} != $value)
            ->map(fn ($value, $field) => ['old' => $user->{$field}, 'new' => $value]);
        if ($changes->isEmpty()) {
            return to_route('hams.account.show')->with('success', trans('hams/account.no_changes'));
        }
        $user->forceFill($data)->saveQuietly();
        $this->log($user, ActionType::ProfileUpdated, $changes->all());

        return to_route('hams.account.show')->with('success', trans('hams/account.profile_saved'));
    }

    /**
     * Needs the current password (counted against the sign-in lockout). Afterwards every other device is signed out,
     * "Keep me signed in" and API keys stop working, and the user is told by email.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        abort_if(config('app.lock_passwords') || $user->ldap_import == '1', 403);
        $request->validate([
            'current_password' => ['required', 'string'],
            // bail + string first: the complexity rules expect text and fail with a 500 on an array.
            'password' => array_merge(['bail', 'string'], explode('|', Setting::passwordComplexityRulesSaving('store')), ['confirmed']),
        ]);
        $this->checkCurrentPassword($request, $user, 'current_password');
        $password = (string) $request->input('password');
        if (Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => trans('hams/account.password_same')]);
        }
        if (str_contains(Setting::passwordComplexityRulesSaving('store'), 'disallow_same_pwd_as_user_fields')
            && in_array($password, [$user->username, $user->email, $user->first_name, $user->last_name], true)) {
            throw ValidationException::withMessages(['password' => trans('validation.disallow_same_pwd_as_user_fields')]);
        }

        $user->forceFill(['password' => Hash::make($password)])->saveQuietly();
        // Every key of this user, whichever client issued it.
        Passport::token()->where('user_id', $user->id)->update(['revoked' => true]);
        $this->endOtherSessions($request, $user);
        $this->log($user, ActionType::PasswordChanged);
        if ($user->email) {
            // The password is already saved; a mail outage is reported, not shown to the user as a failure.
            rescue(fn () => $user->notify(new HamsPasswordChangedNotification));
        }

        return to_route('hams.account.show')->with('success', trans('hams/account.password_saved'));
    }

    /**
     * Sends a link to the new address; nothing changes until that link is opened by this user.
     */
    public function requestEmailChange(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'email_password' => ['required', 'string'],
        ]);
        $this->checkCurrentPassword($request, $user, 'email_password');
        $email = Str::lower(trim($data['email']));
        if ($email === Str::lower((string) $user->email)) {
            throw ValidationException::withMessages(['email' => trans('hams/account.email_same')]);
        }
        $this->ensureEmailIsFree($email, $user);
        // Only links actually sent count, so typos on the form do not block the change.
        $sendKey = 'hams-email-link:'.$user->id;
        if (RateLimiter::tooManyAttempts($sendKey, self::EMAIL_LINKS_PER_HOUR)) {
            throw ValidationException::withMessages(['email' => trans('hams/account.email_too_many',
                ['minutes' => (int) ceil(RateLimiter::availableIn($sendKey) / 60)])]);
        }

        // The link carries the address encrypted and a fingerprint of the current one, so it stops working after any
        // other email change.
        $link = URL::temporarySignedRoute('hams.account.email.confirm', now()->addHours(self::EMAIL_LINK_HOURS), [
            'user' => $user->id, 'email' => encrypt($email), 'from' => $this->fingerprint($user),
        ]);
        Notification::route('mail', $email)->notify(new HamsVerifyNewEmailNotification($link, self::EMAIL_LINK_HOURS));
        RateLimiter::hit($sendKey, 3600);

        return to_route('hams.account.show')->with('success', trans('hams/account.email_link_sent', ['email' => $email]));
    }

    public function confirmEmailChange(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        abort_unless((int) $request->query('user') === $user->id && hash_equals($this->fingerprint($user), (string) $request->query('from')), 403);
        try {
            $email = decrypt((string) $request->query('email'));
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            abort(403);
        }
        try {
            $this->ensureEmailIsFree($email, $user);
        } catch (ValidationException $e) {
            return to_route('hams.account.show')->withErrors($e->errors());
        }

        $old = $user->email;
        $changes = ['email' => ['old' => $old, 'new' => $email]];
        $update = ['email' => $email];
        // HAMS signs in by email, and accounts it creates use the email as the username, so both move together.
        if ($user->username !== null && Str::lower($user->username) === Str::lower((string) $old)) {
            $update['username'] = $email;
            $changes['username'] = ['old' => $user->username, 'new' => $email];
        }
        $user->forceFill($update)->saveQuietly();
        $this->log($user, ActionType::EmailChanged, $changes);
        if ($old) {
            rescue(fn () => Notification::route('mail', $old)->notify(new HamsEmailChangedNotification($email)));
        }

        return to_route('hams.account.show')->with('success', trans('hams/account.email_saved'));
    }

    public function signOutDevice(Request $request, string $device): RedirectResponse
    {
        $user = $this->account($request);
        $session = $this->devices($request)->firstWhere('key', $device);
        abort_unless($session && ! $session['current'], 404);
        DB::table('sessions')->where('id', $session['id'])->where('user_id', $user->id)->delete();
        $this->forgetRememberedDevices($request, $user);
        $this->log($user, ActionType::DeviceSignedOut, ['device' => ['old' => $session['browser'].' · '.$session['platform'], 'new' => null]]);

        return to_route('hams.account.show')->with('success', trans('hams/account.device_signed_out'));
    }

    public function signOutOtherDevices(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        $count = $this->endOtherSessions($request, $user);
        $this->log($user, ActionType::DeviceSignedOut, ['devices' => ['old' => $count, 'new' => 0]]);

        return to_route('hams.account.show')->with('success', trans('hams/account.devices_signed_out'));
    }

    /** Every HAMS role has a profile; native Snipe-IT accounts keep Snipe-IT's own pages. */
    private function account(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->hamsRole(), 403);

        return $user;
    }

    /**
     * A wrong current password counts as a failed sign-in: same counter, limit and lockout as the sign-in form.
     */
    private function checkCurrentPassword(Request $request, User $user, string $field): void
    {
        $key = Str::transliterate(Str::lower((string) $user->username).'|'.$request->ip());
        $max = (int) config('auth.login_throttle.max_attempts');
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages([$field => trans('auth.throttle', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }
        if (! Hash::check((string) $request->input($field), $user->password)) {
            RateLimiter::hit($key, (int) config('auth.login_throttle.lockout_duration'));
            throw ValidationException::withMessages([$field => trans('validation.custom.hashed_pass')]);
        }
        RateLimiter::clear($key);
    }

    /** Refuses an address already used by any HAMS account, as an email or a sign-in name; the owner is never named. */
    private function ensureEmailIsFree(string $email, User $user): void
    {
        $taken = User::withoutGlobalScopes()->withTrashed()->where('id', '!=', $user->id)
            ->where(fn ($query) => $query->whereRaw('LOWER(email) = ?', [$email])->orWhereRaw('LOWER(username) = ?', [$email]))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['email' => trans('hams/account.email_taken')]);
        }
    }

    private function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->id.'|'.Str::lower((string) $user->email), (string) config('app.key'));
    }

    /**
     * The user's live sessions, newest first, each with id, key, browser, platform, ip, last_active and current.
     * The key is derived from the session id, so the id never reaches the page.
     */
    private function devices(Request $request): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::table('sessions')->where('user_id', $request->user()->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->orderByDesc('last_activity')->get()
            ->map(fn ($session) => [
                'id' => (string) $session->id,
                'key' => hash_hmac('sha256', $session->id, (string) config('app.key')),
                'ip' => $session->ip_address === null ? null : (string) $session->ip_address,
                'last_active' => \Illuminate\Support\Carbon::createFromTimestamp($session->last_activity),
                'current' => $session->id === $request->session()->getId(),
            ] + self::describeAgent((string) $session->user_agent));
    }

    /**
     * Browser and system names from a user agent, enough to tell a user's own devices apart.
     *
     * @return array{browser: string, platform: string}
     */
    public static function describeAgent(string $agent): array
    {
        $find = function (array $names) use ($agent): ?string {
            $marker = collect(array_keys($names))->first(fn (string $marker) => str_contains($agent, $marker));

            return $marker === null ? null : $names[$marker];
        };
        $browser = $find(['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser/' => 'Samsung Internet', 'Firefox/' => 'Firefox',
            'CriOS/' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari']);
        $platform = $find(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows',
            'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux']);

        return ['browser' => $browser ?? trans('hams/account.unknown_browser'), 'platform' => $platform ?? trans('hams/account.unknown_device')];
    }

    /**
     * Ends every session of the user except this one, and stops "Keep me signed in" from bringing them back.
     */
    private function endOtherSessions(Request $request, User $user): int
    {
        $count = DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $this->forgetRememberedDevices($request, $user);

        return $count;
    }

    /**
     * A new remember token invalidates every "Keep me signed in" cookie; this device gets a fresh one if it had one.
     */
    private function forgetRememberedDevices(Request $request, User $user): void
    {
        $remembered = $request->hasCookie(Auth::guard('web')->getRecallerName());
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();
        if ($remembered) {
            Auth::guard('web')->login($user, true);
        }
    }

    /**
     * Account history entry in Snipe-IT's action_logs, where the HAMS history reads account actions.
     *
     * @param  array<string, mixed>  $changes
     */
    private function log(User $user, ActionType $type, array $changes = []): void
    {
        $log = new Actionlog;
        $log->item_type = User::class;
        $log->item_id = $user->id;
        $log->target_type = User::class;
        $log->target_id = $user->id;
        $log->created_by = $user->id;
        $log->log_meta = $changes ? json_encode($changes) : null;
        $log->logaction($type);
    }
}
