@extends('layouts.hams-auth')

@section('title', trans('admin/settings/general.two_factor'))

@section('panel')
    <h1>{{ trans('admin/settings/general.two_factor') }}</h1>

    @include('partials.hams-notices')

    <form method="POST" action="{{ route('two-factor') }}">
        @csrf
        <label>{{ trans('admin/settings/general.two_factor_secret') }}
            <input type="text" name="two_factor_secret" inputmode="numeric" autocomplete="one-time-code" required autofocus>
        </label>
        <div class="footer"><button type="submit" class="button primary">{{ trans('general.submit') }}</button></div>
    </form>

    {{-- Cancelling signs the half-authenticated user out. --}}
    <form method="POST" action="{{ route('logout.post') }}" class="auth-links">
        @csrf
        <button type="submit" class="plain">{{ trans('general.cancel') }}</button>
    </form>
@stop
