{{-- Super Admin user access screen. Shows accounts only, never a property's assets, rooms, inspections or repairs. --}}
@extends('hams.shell')

@section('title', trans('hams.user_access'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
@endpush

@section('shell')
<main id="main" class="access" tabindex="-1">
    <header class="page-head">
        <div>
            <h1>{{ trans('hams.user_access') }}</h1>
            <p>{{ trans('hams.user_access_intro') }}</p>
        </div>
        <div class="page-actions">
        <a class="button" href="{{ route('hams.access.rights.index') }}"><i class="fas fa-user-shield" aria-hidden="true"></i>{{ trans('hams/role-rights.open') }}</a>
        @unless (auth()->user()->hamsRole())
            <a class="button" href="{{ route('home') }}">{{ trans('hams.back_to_admin') }}</a>
        @endunless
        <button type="button" class="button primary" data-opens="invite"><i class="fas fa-user-plus" aria-hidden="true"></i>{{ trans('hams.invite_people') }}</button>
        </div>
    </header>

    @include('partials.hams-notices')

    {{-- Closed until it is needed, so the list comes first (TI2-190); a refused invite opens it again with what was typed. --}}
    @php($canInviteSuperAdmin = auth()->user()->isSuperUser())
    <details class="invite-panel" id="invite" @if (old('people') !== null) open @endif>
        <summary hidden>{{ trans('hams.invite_people') }}</summary>
        <section class="panel">
        <header class="panel-head"><h2>{{ trans($canInviteSuperAdmin ? 'hams.invite_title_break_glass' : 'hams.invite_title') }}</h2></header>
        @if ($properties->isEmpty() && ! $canInviteSuperAdmin)
            <p class="pad">{{ trans('hams.no_properties') }}</p>
        @else
            <form method="POST" action="{{ route('hams.access.store') }}" data-busy="{{ trans('hams.form_wait') }}">
                @csrf
                <x-hams-invite-rows
                    :roles="$canInviteSuperAdmin ? ['property' => trans('hams.roles.property'), 'system' => trans('hams.roles.system')] : []"
                    :properties="$properties->pluck('company')"
                    :property-required="! $canInviteSuperAdmin"
                    :departments="$departments->isEmpty() ? null : $departments"
                    :no-department="trans('hams.whole_property')"
                    :department-hint="trans('hams.whole_property_hint')" />
                <div class="footer">
                    <small>{{ trans('hams.invite_help') }}@if ($canInviteSuperAdmin) {{ trans('hams.invite_role_help') }}@endif</small>
                    <button type="submit" class="button primary" data-invite-send>{{ trans('hams.send_invite') }}</button>
                </div>
            </form>
        @endif
        </section>
    </details>

    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams.accounts') }}</h2></header>
        <form method="GET" action="{{ route('hams.access.index') }}" class="filters" role="search">
            <x-hams-people-search :search="$search" />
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
                <a class="button" href="{{ route('hams.access.index') }}">{{ trans('hams.clear_filters') }}</a>
            </div>
        </form>

        <div class="table-scroll">
        <table class="sample-table wide-table">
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
                    <td class="email-cell" title="{{ $account->email }}" data-label="{{ trans('hams.email') }}">{!! str_replace('@', '@<wbr>', e($account->email)) !!}</td>
                    <td data-label="{{ trans('hams.role') }}"><x-hams-role :user="$account" /></td>
                    <td data-label="{{ trans('hams.property') }}">{{ $account->companies->pluck('name')->join(', ') ?: trans('hams.no_property') }}
                        @if ($account->department)<small class="base-right">{{ $account->department->name }}</small>@elseif ($account->department_id)<small class="base-right">{{ trans('hams.removed_department') }}</small>@endif
                    </td>
                    <td data-label="{{ trans('hams.status') }}"><span class="status-badge {{ $status }}">{{ trans('hams.statuses.'.$status) }}</span></td>
                    <td data-label="{{ trans('hams.last_sign_in') }}">{{ $account->last_login ? \App\Helpers\HamsTime::dateTime($account->last_login) : trans('hams.never') }}</td>
                    <td data-label="{{ trans('hams.actions') }}">
                        @if ($status === 'revoked')
                            <x-hams-actions-menu :user="$account">
                                <x-hams-reason-action :for="$account->id" :label="trans('hams.restore')" :action="route('hams.access.restore', $account)" :reason-label="trans('hams.restore_reason')" />
                            </x-hams-actions-menu>
                        @elseif ($account->id !== auth()->id() && ! $account->isSuperUser())
                            <x-hams-actions-menu :user="$account">
                            @if ($status === 'invited')
                                <form method="POST" action="{{ route('hams.access.resend', $account) }}" data-busy="{{ trans('hams.form_wait') }}">
                                    @csrf
                                    <button type="submit" class="button">{{ trans('hams.resend_invite') }}</button>
                                </form>
                            @endif
                            {{-- A Super Admin moves people up to Property Admin or a Property Admin down to Staff, only within a property. --}}
                            @if ($account->hamsRole() !== 'system' && $account->companies->isNotEmpty())
                                @php($fromPropertyAdmin = $account->hamsRole() === 'property')
                                <x-hams-role-change :for="$account->id" :extra="$account->hamsExtraWork()"
                                    :role="$fromPropertyAdmin ? 'staff' : 'property'"
                                    :action="route('hams.access.role', $account)"
                                    :effect="trans($fromPropertyAdmin ? 'hams.role_effects.property_to_staff' : 'hams.role_effects.to_property', ['name' => $account->full_name, 'property' => $account->companies->pluck('name')->join(', ')])" />
                            @endif
                            {{-- A Property Admin with a department manages only its people; without one, the whole property. --}}
                            @php($accountDepartments = $account->companies->count() === 1 ? $departments->where('company_id', $account->companies->first()->id) : collect())
                            @if ($account->hamsRole() !== 'system' && ($accountDepartments->isNotEmpty() || $account->department_id))
                                <x-hams-department-change :for="$account->id" :action="route('hams.access.department', $account)"
                                    :departments="$accountDepartments"
                                    :current="$account->department"
                                    :no-department="trans($account->hamsRole() === 'property' ? 'hams.whole_property' : 'hams.no_department')"
                                    :hint="$account->hamsRole() === 'property' ? trans('hams.clear_department_hint') : null" />
                            @endif
                            <a class="button revoke" href="{{ route('hams.access.revoke.confirm', $account) }}">{{ trans('hams.revoke') }}</a>
                            </x-hams-actions-menu>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">{{ $search === '' ? trans('hams.no_accounts') : trans('hams.no_match', ['search' => $search]) }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    @if ($properties->isNotEmpty())
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams.properties') }}</h2></header>
            <div class="table-scroll">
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
            </div>
        </section>
    @endif
</main>
@stop
