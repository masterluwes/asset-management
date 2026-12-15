{{-- Super Admin user access screen. Shows accounts only, never a property's assets, rooms, inspections or repairs. --}}
@extends('layouts.hams')

@section('title', trans('hams.user_access'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
@endpush

@section('content')
<main id="main" class="access" tabindex="-1">
    <header class="page-head">
        <div>
            <h1>{{ trans('hams.user_access') }}</h1>
            <p>{{ trans('hams.user_access_intro') }}</p>
        </div>
        @if (auth()->user()->hamsRole())
            <a class="button" href="{{ route('hams.workspace') }}">{{ trans('hams.back_to_workspace') }}</a>
        @else
            <a class="button" href="{{ route('home') }}">{{ trans('hams.back_to_admin') }}</a>
        @endif
    </header>

    @include('partials.hams-notices')

    <section class="panel">
        @php($canInviteSuperAdmin = auth()->user()->isSuperUser())
        <header class="panel-head"><h2>{{ trans($canInviteSuperAdmin ? 'hams.invite_title_break_glass' : 'hams.invite_title') }}</h2></header>
        @if ($properties->isEmpty() && ! $canInviteSuperAdmin)
            <p class="pad">{{ trans('hams.no_properties') }}</p>
        @else
            <form method="POST" action="{{ route('hams.access.store') }}">
                @csrf
                <div class="formgrid">
                    <label>{{ trans('hams.first_name') }}
                        <input type="text" name="first_name" value="{{ old('first_name') }}" required maxlength="191">
                    </label>
                    <label>{{ trans('hams.last_name') }}
                        <input type="text" name="last_name" value="{{ old('last_name') }}" maxlength="191">
                    </label>
                    <label>{{ trans('hams.email') }}
                        <input type="email" name="email" value="{{ old('email') }}" required maxlength="191" autocomplete="off">
                    </label>
                    @if ($canInviteSuperAdmin)
                        <label>{{ trans('hams.role') }}
                            <select name="role">
                                @foreach (['property', 'system'] as $role)
                                    <option value="{{ $role }}" @selected(old('role', 'property') === $role)>{{ trans('hams.roles.'.$role) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label>{{ trans('hams.property') }}
                        <select name="company_id" @required(! $canInviteSuperAdmin)>
                            <option value="">{{ trans('hams.choose_property') }}</option>
                            @foreach ($properties as $property)
                                <option value="{{ $property['company']->id }}" @selected(old('company_id') == $property['company']->id)>{{ $property['company']->name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="footer">
                    <small>{{ trans('hams.invite_help') }}@if ($canInviteSuperAdmin) {{ trans('hams.invite_role_help') }}@endif</small>
                    <button type="submit" class="button primary">{{ trans('hams.send_invite') }}</button>
                </div>
            </form>
        @endif
    </section>

    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams.accounts') }}</h2></header>
        <form method="GET" action="{{ route('hams.access.index') }}" class="filters">
            <label>{{ trans('hams.property') }}
                <select name="company_id">
                    <option value="">{{ trans('hams.all_properties') }}</option>
                    @foreach ($properties as $property)
                        <option value="{{ $property['company']->id }}" @selected(($filters['company_id'] ?? '') == $property['company']->id)>{{ $property['company']->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ trans('hams.role') }}
                <select name="role">
                    <option value="">{{ trans('hams.all_roles') }}</option>
                    @foreach (trans('hams.roles') as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['role'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ trans('hams.status') }}
                <select name="status">
                    <option value="">{{ trans('hams.all_statuses') }}</option>
                    @foreach (trans('hams.statuses') as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="filter-actions">
                <button type="submit" class="button">{{ trans('hams.filter') }}</button>
                <a href="{{ route('hams.access.index') }}">{{ trans('hams.clear_filters') }}</a>
            </div>
        </form>

        <table class="sample-table">
            <thead>
                <tr>
                    <th>{{ trans('hams.name') }}</th>
                    <th>{{ trans('hams.email') }}</th>
                    <th>{{ trans('hams.role') }}</th>
                    <th>{{ trans('hams.property') }}</th>
                    <th>{{ trans('hams.status') }}</th>
                    <th>{{ trans('hams.last_sign_in') }}</th>
                    <th>{{ trans('hams.actions') }}</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($users as $account)
                @php($status = $account->hamsStatus())
                <tr>
                    <td data-label="{{ trans('hams.name') }}">{{ $account->full_name }}</td>
                    <td data-label="{{ trans('hams.email') }}">{{ $account->email }}</td>
                    <td data-label="{{ trans('hams.role') }}"><x-hams-role :user="$account" /></td>
                    <td data-label="{{ trans('hams.property') }}">{{ $account->companies->pluck('name')->join(', ') ?: trans('hams.no_property') }}</td>
                    <td data-label="{{ trans('hams.status') }}"><span class="status-badge {{ $status }}">{{ trans('hams.statuses.'.$status) }}</span></td>
                    <td data-label="{{ trans('hams.last_sign_in') }}">{{ $account->last_login ? Helper::getFormattedDateObject($account->last_login, 'datetime', false) : trans('hams.never') }}</td>
                    <td data-label="{{ trans('hams.actions') }}"><div class="row-actions">
                        @if ($status === 'revoked')
                            <form method="POST" action="{{ route('hams.access.restore', $account) }}" class="inline">
                                @csrf
                                <input type="text" name="reason" required maxlength="1000" placeholder="{{ trans('hams.restore_reason') }}" aria-label="{{ trans('hams.restore_reason') }}">
                                <button type="submit" class="button">{{ trans('hams.restore') }}</button>
                            </form>
                        @elseif ($account->id !== auth()->id() && ! $account->isSuperUser())
                            @if ($status === 'invited')
                                <form method="POST" action="{{ route('hams.access.resend', $account) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="button">{{ trans('hams.resend_invite') }}</button>
                                </form>
                            @endif
                            <a class="button" href="{{ route('hams.access.revoke.confirm', $account) }}">{{ trans('hams.revoke') }}</a>
                            {{-- Property Admin is the only role a Super Admin can assign, and only within a property. --}}
                            @if (in_array($account->hamsRole(), ['staff', 'maintenance', null], true) && $account->companies->isNotEmpty())
                                <details class="role-change">
                                    <summary class="button">{{ trans('hams.make_property_admin') }}</summary>
                                    <form method="POST" action="{{ route('hams.access.property-admin', $account) }}" class="inline">
                                        @csrf
                                        <input type="text" name="reason" required maxlength="1000" placeholder="{{ trans('hams.reason') }}" aria-label="{{ trans('hams.role_reason') }}">
                                        <button type="submit" class="button primary">{{ trans('general.save') }}</button>
                                    </form>
                                </details>
                            @endif
                        @endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="7">{{ trans('hams.no_accounts') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    @if ($properties->isNotEmpty())
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams.properties') }}</h2></header>
            <table class="sample-table">
                <thead><tr><th>{{ trans('hams.property') }}</th><th>{{ trans('hams.active_property_admins') }}</th></tr></thead>
                <tbody>
                @foreach ($properties as $property)
                    <tr>
                        <td data-label="{{ trans('hams.property') }}">{{ $property['company']->name }}</td>
                        <td data-label="{{ trans('hams.active_property_admins') }}">
                            @if ($property['admins'] === 0)
                                <span class="status-badge warn">{{ trans('hams.no_active_admin') }}</span>
                            @else
                                {{ $property['admins'] }}
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
</main>
@stop
