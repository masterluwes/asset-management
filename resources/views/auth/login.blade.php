{{-- Same look as the HAMS workspace sign-in screen (public/hams/workspace.js authScreen), with Snipe-IT's login options. --}}
@extends('layouts.hams')

@section('title', trans('general.sign_in'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    @include('hams.partials.form-basics')
@endpush

@php($autocomplete = config('auth.login_autocomplete') === true ? 'on' : 'off')

@section('content')
<main id="main" class="auth" tabindex="-1">
    <div>
        <div class="brand"><span class="monogram" aria-hidden="true">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></div>

        <section class="panel pad">
            <h1>{{ trans('general.sign_in') }}</h1>
            <p>{{ trans('general.hams_sign_in_intro') }}</p>

            @if ($snipeSettings->login_note)
                <div class="notice">{!! Helper::parseEscapedMarkedown($snipeSettings->login_note) !!}</div>
            @endif

            @if ($message = session('error') ?? $errors->first('username') ?: $errors->first('password'))
                <p class="notice error" role="alert">{{ $message }}</p>
            @elseif ($message = session('success'))
                <p class="notice" role="status">{{ $message }}</p>
            @endif

            @if (($snipeSettings->google_login == '1') && ($snipeSettings->google_client_id != '') && ($snipeSettings->google_client_secret != ''))
                <a href="{{ route('google.redirect') }}" class="button sso">
                    <i class="fa-brands fa-google" aria-hidden="true"></i>
                    {{ trans('auth/general.google_login') }}
                </a>
                <div class="separator">{{ strtoupper(trans('general.or')) }}</div>
            @endif

            @if (config('app.require_saml'))
                <div class="footer"><a class="button primary" href="{{ route('saml.login') }}">{{ trans('auth/general.saml_login') }}</a></div>
            @else
                <form method="POST" action="{{ url('/login') }}" autocomplete="{{ $autocomplete }}">
                    @csrf

                    {{-- Keeps Chrome from autofilling when login autocomplete is turned off. --}}
                    <input type="text" name="prevent_autofill" value="" style="display:none;" aria-hidden="true">
                    <input type="password" name="password_fake" value="" style="display:none;" aria-hidden="true">

                    {{-- HAMS accounts use their email address as the Snipe-IT username. --}}
                    <label>{{ trans('general.hams_identifier') }}
                        <input type="text" name="username" autocomplete="{{ $autocomplete }}" autocapitalize="off" spellcheck="false"
                               value="{{ old('username') }}" required autofocus>
                    </label>
                    <label>{{ trans('admin/users/table.password') }}
                        <input type="password" name="password" autocomplete="{{ $autocomplete }}" required>
                    </label>
                    <label class="check"><input type="checkbox" name="remember" value="1"> {{ trans('auth/general.remember_me') }}</label>

                    <div class="footer"><button type="submit" class="button primary">{{ trans('general.sign_in') }}</button></div>
                </form>

                <div class="auth-links">
                    @if ($snipeSettings->custom_forgot_pass_url)
                        <a href="{{ $snipeSettings->custom_forgot_pass_url }}" rel="noopener">{{ trans('auth/general.forgot_password') }}</a>
                    @else
                        <a href="{{ route('password.request') }}">{{ trans('auth/general.forgot_password') }}</a>
                    @endif

                    @if ($snipeSettings->saml_enabled)
                        <a href="{{ route('saml.login') }}">{{ trans('auth/general.saml_login') }}</a>
                    @endif
                </div>
            @endif
        </section>

        @env('local')
            <details class="hams-development">
                <summary>{{ trans('general.hams_development') }}</summary>
                @include('partials.hams-preview-link')
            </details>
        @endenv
    </div>
</main>
@stop
