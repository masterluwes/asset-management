@extends('layouts.hams-auth')

@section('title', trans('hams.choose_password'))

@section('panel')
    <h1>{{ trans('hams.choose_password') }}</h1>

    @include('partials.hams-notices')

    @if (! $linkWorks)
        <p class="notice error" role="alert">{{ trans('hams.link_used') }}</p>
    @else
    <form method="POST" action="{{ url('/password/reset') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <label>{{ trans('general.email') }}
            <input type="text" name="username" inputmode="email" autocomplete="username" autocapitalize="off" spellcheck="false"
                   value="{{ old('username', $username) }}" required>
        </label>
        <label>{{ trans('admin/users/table.password') }}
            <input type="password" name="password" autocomplete="new-password" required autofocus>
        </label>
        <label>{{ trans('admin/users/table.password_confirm') }}
            <input type="password" name="password_confirmation" autocomplete="new-password" required>
        </label>

        <div class="footer"><button type="submit" class="button primary">{{ trans('hams.save_password') }}</button></div>
    </form>
    @endif

    <div class="auth-links"><a href="{{ route('login') }}">{{ trans('general.hams_back_to_sign_in') }}</a></div>
@stop
