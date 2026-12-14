{{-- Same look as the HAMS workspace sign-in screen (public/hams/workspace.js authScreen). --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Sign in · HAMS</title>
    <link rel="stylesheet" href="{{ url('css/build/fontawesome.css') }}">
    <link rel="stylesheet" href="{{ url('hams/workspace.css') }}">
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
</head>
<body>
<main id="main" class="auth" tabindex="-1">
    <div>
        <div class="brand"><span class="monogram" aria-hidden="true">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></div>

        <section class="panel pad">
            <h1>Sign in</h1>
            <p>Access your property workspace.</p>

            @if ($message = session('error') ?? $errors->first('username') ?: $errors->first('password'))
                <p class="notice error" role="alert">{{ $message }}</p>
            @elseif ($message = session('success'))
                <p class="notice" role="status">{{ $message }}</p>
            @endif

            @if (config('app.require_saml'))
                <div class="footer"><a class="button primary" href="{{ route('saml.login') }}">{{ trans('auth/general.saml_login') }}</a></div>
            @else
                <form method="POST" action="{{ url('/login') }}">
                    @csrf
                    {{-- HAMS accounts use their email address as the Snipe-IT username. --}}
                    <label>Email
                        <input type="text" name="username" inputmode="email" autocomplete="username" autocapitalize="off" spellcheck="false"
                               value="{{ old('username') }}" required autofocus>
                    </label>
                    <label>Password
                        <input type="password" name="password" autocomplete="current-password" required>
                    </label>
                    <div class="footer"><button type="submit" class="button primary">Sign in</button></div>
                </form>

                <div class="auth-links">
                    <a href="{{ $snipeSettings->custom_forgot_pass_url ?: route('password.request') }}">Forgot password?</a>
                </div>
            @endif
        </section>

        @include('partials.hams-preview-link')
    </div>
</main>
</body>
</html>
