@extends('hams.assets.layout')
@section('title', trans('hams/account.title'))
@section('crumbs')@endsection
@section('page')
    @include('hams.partials.top-error', ['beside' => ['first_name', 'mobile', 'current_password', 'password', 'email', 'email_password']])
    <p class="location-intro">{{ trans('hams/account.intro') }}</p>

    <div class="account-grid">
        <section class="panel register-panel" aria-labelledby="account-details">
            <header class="panel-head"><h2 id="account-details">{{ trans('hams/account.details') }}</h2></header>
            <form method="post" action="{{ route('hams.account.profile') }}" class="property-fields">
                @csrf
                @method('PATCH')
                <div class="formgrid">
                    <label>{{ trans('hams/account.first_name') }}
                        <input name="first_name" maxlength="191" required autocomplete="given-name" value="{{ is_string(old('first_name')) ? old('first_name') : $user->first_name }}" @error('first_name') aria-invalid="true" @enderror>
                        @error('first_name')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <label>{{ trans('hams/account.last_name') }}
                        <input name="last_name" maxlength="191" autocomplete="family-name" value="{{ is_string(old('last_name')) ? old('last_name') : $user->last_name }}">
                    </label>
                </div>
                <label>{{ trans('hams/account.mobile') }}
                    <input name="mobile" type="tel" maxlength="35" autocomplete="tel" value="{{ is_string(old('mobile')) ? old('mobile') : $user->mobile }}" @error('mobile') aria-invalid="true" @enderror>
                    <small>{{ trans('hams/account.mobile_hint') }}</small>
                    @error('mobile')<span class="error">{{ $message }}</span>@enderror
                </label>
                <dl class="account-facts">
                    <div><dt>{{ trans('hams/account.email') }}</dt><dd>{{ $user->email }}</dd></div>
                    <div><dt>{{ trans('hams/account.role') }}</dt><dd><x-hams-role :user="$user" /></dd></div>
                    <div><dt>{{ trans('hams/account.property') }}</dt><dd>{{ $property ? $property->name.' · '.$property->property_code : trans('hams/account.no_property') }}</dd></div>
                </dl>
                <small>{{ trans('hams/account.managed_by_admin') }}</small>
                <div class="filter-actions"><button class="button primary">{{ trans('hams/account.save') }}</button></div>
            </form>
        </section>

        <section class="panel register-panel" aria-labelledby="account-password">
            <header class="panel-head"><h2 id="account-password">{{ trans('hams/account.password') }}</h2></header>
            <form method="post" action="{{ route('hams.account.password') }}" class="property-fields">
                @csrf
                <p>{{ trans('hams/account.password_intro') }}</p>
                <label>{{ trans('hams/account.current_password') }}
                    <input name="current_password" type="password" required autocomplete="current-password" @error('current_password') aria-invalid="true" @enderror>
                    @error('current_password')<span class="error">{{ $message }}</span>@enderror
                </label>
                <div class="formgrid">
                    <label>{{ trans('hams/account.new_password') }}
                        <input name="password" type="password" required autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                        @error('password')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <label>{{ trans('hams/account.confirm_password') }}
                        <input name="password_confirmation" type="password" required autocomplete="new-password">
                    </label>
                </div>
                <div class="filter-actions"><button class="button primary">{{ trans('hams/account.password_save') }}</button></div>
            </form>
        </section>

        <section class="panel register-panel" aria-labelledby="account-email">
            <header class="panel-head"><h2 id="account-email">{{ trans('hams/account.change_email') }}</h2></header>
            <form method="post" action="{{ route('hams.account.email') }}" data-busy="{{ trans('hams.form_wait') }}" class="property-fields">
                @csrf
                <p>{{ trans('hams/account.email_intro') }}</p>
                <label>{{ trans('hams/account.new_email') }}
                    <input name="email" type="email" maxlength="191" required autocomplete="email" value="{{ is_string(old('email')) ? old('email') : '' }}" @error('email') aria-invalid="true" @enderror>
                    @error('email')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams/account.current_password') }}
                    <input name="email_password" type="password" required autocomplete="current-password" @error('email_password') aria-invalid="true" @enderror>
                    @error('email_password')<span class="error">{{ $message }}</span>@enderror
                </label>
                <div class="filter-actions"><button class="button primary">{{ trans('hams/account.email_send') }}</button></div>
            </form>
        </section>

        <section class="panel register-panel" aria-labelledby="account-devices">
            <header class="panel-head"><h2 id="account-devices">{{ trans('hams/account.devices') }}</h2></header>
            <div class="property-fields">
                <p>{{ trans('hams/account.devices_intro') }}</p>
                @if (! $databaseSessions)
                    <p class="feedback error">{{ trans('hams/account.devices_unavailable') }}</p>
                @else
                    <ul class="device-list">
                        @foreach ($devices as $device)
                            <li>
                                <div>
                                    <strong>{{ $device['browser'] }} &middot; {{ $device['platform'] }}</strong>
                                    @if ($device['current'])<span class="badge">{{ trans('hams/account.this_device') }}</span>@endif
                                    <small>{{ trans('hams/account.last_active') }}: <time datetime="{{ $device['last_active']->toIso8601String() }}">{{ $device['last_active']->diffForHumans() }}</time>@if ($device['ip']) &middot; {{ $device['ip'] }}@endif</small>
                                </div>
                                @unless ($device['current'])
                                    <form method="post" action="{{ route('hams.account.devices.destroy', $device['key']) }}" data-busy="{{ trans('hams.form_wait') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="button">{{ trans('hams/account.sign_out') }}<span class="sr-only"> {{ $device['browser'] }} &middot; {{ $device['platform'] }}</span></button>
                                    </form>
                                @endunless
                            </li>
                        @endforeach
                    </ul>
                    @if ($devices->where('current', false)->isEmpty())
                        <p>{{ trans('hams/account.no_devices') }}</p>
                    @else
                        <form method="post" action="{{ route('hams.account.devices.others') }}" data-busy="{{ trans('hams.form_wait') }}">
                            @csrf
                            @method('DELETE')
                            <button class="button danger">{{ trans('hams/account.sign_out_others') }}</button>
                        </form>
                    @endif
                @endif
            </div>
        </section>
    </div>
@stop
