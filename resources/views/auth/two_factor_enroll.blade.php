@extends('layouts.hams-auth')

@section('title', trans('admin/settings/general.two_factor_enrollment'))

@section('panel')
    <h1>{{ trans('admin/settings/general.two_factor_enrollment') }}</h1>
    <p>{{ trans('admin/settings/general.two_factor_enrollment_text') }}</p>

    @include('partials.hams-notices')

    <div class="qr">{!! $barcode_obj->getHtmlDiv() !!}</div>

    <form method="POST" action="{{ route('two-factor') }}">
        @csrf
        <label>{{ trans('admin/settings/general.two_factor_secret') }}
            <input type="text" name="two_factor_secret" inputmode="numeric" autocomplete="one-time-code" required autofocus>
        </label>
        <div class="footer"><button type="submit" class="button primary">{{ trans('admin/settings/general.two_factor_config_complete') }}</button></div>
    </form>

    <form method="POST" action="{{ route('logout.post') }}" class="auth-links">
        @csrf
        <button type="submit" class="plain">{{ trans('general.cancel') }}</button>
    </form>
@stop
