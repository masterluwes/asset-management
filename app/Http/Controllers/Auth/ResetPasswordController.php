<?php

namespace App\Http\Controllers\Auth;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords;

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = '/';

    protected $username = 'username';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest');
        $this->middleware('throttle:10,1');
    }

    protected function rules()
    {
        return [
            'token' => 'required',
            'username' => 'required',
            'password' => 'confirmed|'.Setting::passwordComplexityRulesSaving('store'),
        ];
    }

    protected function credentials(Request $request)
    {
        return $request->only(
            'username', 'password', 'password_confirmation', 'token'
        );
    }

    public function showResetForm(Request $request, $token = null)
    {
        // Invite and reset emails put the address in the link as ?email=, so the person does not have to retype it.
        // Only plain text is used: a crafted link can send either one as a list.
        $username = collect([$request->input('username'), $request->input('email')])->first(fn ($value) => is_string($value)) ?? '';

        // A used or expired link shows a notice instead of a form that cannot work. An unknown account gets the
        // same page as a bad token, so this tells nobody which accounts exist.
        $user = User::where('username', User::usernameForSignIn($username))->where('activated', '1')->whereNotNull('email')->first();
        $linkWorks = $user && $token && collect([$this->broker(), \Password::broker('invites')])
            ->contains(fn ($broker) => $broker instanceof PasswordBroker && $broker->tokenExists($user, $token));

        return view('auth.passwords.reset')->with(['token' => $token, 'username' => $username, 'linkWorks' => $linkWorks]);
    }

    public function reset(Request $request)
    {

        $broker = $this->broker();

        $messages = [
            'password.not_in' => trans('validation.disallow_same_pwd_as_user_fields'),
        ];

        $request->validate($this->rules());

        $request->merge(['username' => User::usernameForSignIn((string) $request->input('username'))]);

        Log::debug('Checking if '.$request->input('username').' exists');
        // Check to see if the user even exists - we'll treat the response the same to prevent user sniffing
        if ($user = User::where('username', '=', $request->input('username'))->where('activated', '1')->whereNotNull('email')->first()) {
            Log::debug($user->username.' exists');

            // handle the password validation rules set by the admin settings
            if (strpos(Setting::passwordComplexityRulesSaving('store'), 'disallow_same_pwd_as_user_fields') !== false) {
                $request->validate(
                    [
                        'password' => 'required|notIn:["'.$user->email.'","'.$user->username.'","'.$user->first_name.'","'.$user->last_name.'"',
                    ], $messages);
            }

            if ($user->ldap_import != '1') {

                // set the response
                $response = $broker->reset(
                    $this->credentials($request), function ($user, $password) {
                        $this->resetPassword($user, $password);
                    });

                // Invite links are kept in their own table with a longer life (see config/auth.php).
                if ($response === \Password::INVALID_TOKEN) {
                    $response = \Password::broker('invites')->reset(
                        $this->credentials($request), function ($user, $password) {
                            $this->resetPassword($user, $password);
                        });
                }

                // Check if the password reset above actually worked
                if ($response == \Password::PASSWORD_RESET) {
                    Log::debug('Password reset for '.$user->username.' worked');
                    $user->forgetPasswordLinks();

                    return redirect()->guest('login')->with('success', trans('passwords.reset'));
                }

                Log::debug('Password reset for '.$user->username.' FAILED - this user exists but the token is not valid');

                return redirect()->to(Helper::sameOriginUrl(url()->previous()) ?? route('login'))
                    ->withInput($request->only('email'))->with('success', trans('passwords.reset'));
            }

        }

        Log::debug('Password reset for '.$request->input('username').' FAILED - user does not exist or does not have an email address - but make it look like it succeeded');

        return redirect()->guest('login')->with('success', trans('passwords.reset'));

    }
}
