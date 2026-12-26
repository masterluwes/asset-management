@extends('layouts.hams-auth')

@section('title', trans('hams.forgot_title'))

@section('panel')
    <h1>{{ trans('hams.forgot_title') }}</h1>

    @if ($snipeSettings->custom_forgot_pass_url)
        <p><a href="{{ $snipeSettings->custom_forgot_pass_url }}" rel="noopener">{{ trans('auth/general.ldap_reset_password') }}</a></p>
    @else
        <p>{{ trans('general.hams_forgot_password_intro') }}</p>

        @include('partials.hams-notices')

        <form method="POST" action="{{ url('/password/email') }}">
            @csrf

            {{-- HAMS accounts use their email address as the Snipe-IT username. --}}
            <label>{{ trans('general.email') }}
                <input type="text" name="username" inputmode="email" autocomplete="username" autocapitalize="off" spellcheck="false"
                       value="{{ old('username') }}" required autofocus>
            </label>

            <details>
                <summary>{{ trans('general.show_help') }}</summary>
                <p>{{ trans('hams.forgot_help') }}</p>
            </details>

            <div class="footer"><button type="submit" class="button primary">{{ trans('hams.forgot_send') }}</button></div>
        </form>
    @endif

    <div class="auth-links"><a href="{{ route('login') }}">{{ trans('general.hams_back_to_sign_in') }}</a></div>
@stop
