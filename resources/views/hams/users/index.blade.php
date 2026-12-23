{{-- Property Admin users and permissions screen: only the Staff and Maintenance Personnel of their own property. --}}
@extends('hams.shell')

@section('title', trans('hams.users_and_permissions'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
@endpush

@section('shell')
<main id="main" class="access" tabindex="-1">
    <header class="page-head">
        <div>
            <h1>{{ trans('hams.users_and_permissions') }}</h1>
            <p>{{ trans('hams.users_intro', ['property' => $property->name]) }}</p>
        </div>
        <a class="button" href="{{ route('hams.workspace') }}">{{ trans('hams.back_to_workspace') }}</a>
    </header>

    @include('partials.hams-notices')

    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams.invite_person') }}</h2></header>
        {{-- A Property Admin whose department was removed reaches nobody until a Super Admin gives them one again. --}}
        @if ($department?->id === 0)
            <p class="pad">{{ trans('hams.department_removed') }}</p>
        @else
        <form method="POST" action="{{ route('hams.users.store') }}">
            @csrf
            @if ($department)
                <p class="pad">{{ trans('hams.joins_department', ['department' => $department->name]) }}</p>
            @endif
            <x-hams-invite-rows :roles="['staff' => trans('hams.roles.staff'), 'maintenance' => trans('hams.roles.maintenance')]"
                :departments="$department || $departments->isEmpty() ? null : $departments"
                :no-department="trans('hams.no_department')"
                :department-hint="trans('hams.department_hint')" />
            <div class="formgrid">
                <fieldset class="permission-list">
                    <legend>{{ trans('hams.extra_permissions') }}</legend>
                    @foreach (trans('hams.permissions') as $key => $label)
                        <label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, (array) old('permissions', []), true))> {{ $label }}</label>
                    @endforeach
                </fieldset>
            </div>
            <div class="footer">
                <small>{{ trans('hams.invite_person_help') }}</small>
                <button type="submit" class="button primary" data-invite-send>{{ trans('hams.send_invite') }}</button>
            </div>
        </form>
        @endif
    </section>

    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams.team_people', ['team' => $department->name ?? $property->name, 'count' => $users->count()]) }}</h2></header>
        <div class="table-scroll">
        <table class="sample-table">
            <thead>
                <tr>
                    <th>{{ trans('hams.name') }}</th>
                    <th>{{ trans('hams.email') }}</th>
                    <th>{{ trans('hams.role') }}</th>
                    <th>{{ trans('hams.department') }}</th>
                    <th>{{ trans('hams.permissions_title') }}</th>
                    <th>{{ trans('hams.status') }}</th>
                    <th>{{ trans('hams.last_sign_in') }}</th>
                    <th>{{ trans('hams.actions') }}</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($users as $account)
                @php($status = $account->hamsStatus())
                @php($accountPermissions = $granted[$account->id])
                <tr>
                    <td data-label="{{ trans('hams.name') }}">{{ $account->full_name }}</td>
                    <td data-label="{{ trans('hams.email') }}">{{ $account->email }}</td>
                    <td data-label="{{ trans('hams.role') }}">
                        <x-hams-role :user="$account" />
                        <small class="base-right">{{ $roleRights[$account->hamsRole()] ?: trans('hams.base_rights.'.$account->hamsRole()) }}</small>
                    </td>
                    <td data-label="{{ trans('hams.department') }}">{{ $account->department->name ?? trans('hams.no_department') }}</td>
                    <td data-label="{{ trans('hams.permissions_title') }}">
                        {{ collect($accountPermissions)->map(fn ($key) => trans('hams.permissions.'.$key))->join(', ') ?: trans('hams.no_extra_permissions') }}
                    </td>
                    <td data-label="{{ trans('hams.status') }}"><span class="status-badge {{ $status }}">{{ trans('hams.statuses.'.$status) }}</span></td>
                    <td data-label="{{ trans('hams.last_sign_in') }}">{{ $account->last_login ? Helper::getFormattedDateObject($account->last_login, 'datetime', false) : trans('hams.never') }}</td>
                    <td data-label="{{ trans('hams.actions') }}"><div class="row-actions">
                        @if ($status === 'revoked')
                            <form method="POST" action="{{ route('hams.users.restore', $account) }}" class="inline">
                                @csrf
                                <input type="text" name="reason" required maxlength="1000" placeholder="{{ trans('hams.restore_reason') }}" aria-label="{{ trans('hams.restore_reason') }}">
                                <button type="submit" class="button">{{ trans('hams.restore') }}</button>
                            </form>
                        @else
                            <details class="role-change">
                                <summary class="button">{{ trans('hams.permissions_title') }}</summary>
                                <form method="POST" action="{{ route('hams.users.permissions', $account) }}" class="inline">
                                    @csrf
                                    @foreach (trans('hams.permissions') as $key => $label)
                                        <label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $accountPermissions, true))> {{ $label }}</label>
                                    @endforeach
                                    {{-- Extra work (TI2-178): the other role's work on top of the main role, which stays as it is. --}}
                                    @php($extraWork = $account->hamsRole() === 'staff' ? 'maintenance' : 'staff')
                                    <fieldset class="permission-list">
                                        <legend>{{ trans('hams.extra_work') }}</legend>
                                        {{-- What the box showed when the page opened, so only a real change is saved. --}}
                                        <input type="hidden" name="extra_work_was" value="{{ (int) (bool) $account->hamsExtraWork() }}">
                                        <input type="hidden" name="extra_work" value="0">
                                        <label><input type="checkbox" name="extra_work" value="1" @checked($account->hamsExtraWork())> {{ trans('hams.extra_work_options.'.$extraWork) }}</label>
                                        <small class="hint">{{ trans('hams.extra_work_hints.'.$extraWork) }}</small>
                                    </fieldset>
                                    <button type="submit" class="button primary">{{ trans('hams.save_permissions') }}</button>
                                </form>
                            </details>
                            @php($toMaintenance = $account->hamsRole() === 'staff')
                            <x-hams-role-change :for="$account->id" :extra="$account->hamsExtraWork()"
                                :role="$toMaintenance ? 'maintenance' : 'staff'"
                                :action="route('hams.users.role', $account)"
                                :effect="trans($toMaintenance ? 'hams.role_effects.staff_to_maintenance' : 'hams.role_effects.maintenance_to_staff', ['name' => $account->full_name])" />
                            {{-- Only a Property Admin of the whole property moves people between departments, once the property has some. --}}
                            @unless ($department || ($departments->isEmpty() && ! $account->department))
                                <x-hams-department-change :for="$account->id" :action="route('hams.users.department', $account)" :departments="$departments"
                                    :current="$account->department" :no-department="trans('hams.no_department')" />
                            @endunless
                            @if ($status === 'invited')
                                <form method="POST" action="{{ route('hams.users.resend', $account) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="button">{{ trans('hams.resend_invite') }}</button>
                                </form>
                            @endif
                            <details class="role-change">
                                <summary class="button revoke">{{ trans('hams.revoke') }}</summary>
                                <form method="POST" action="{{ route('hams.users.revoke', $account) }}" class="inline">
                                    @csrf
                                    <input type="text" name="reason" required maxlength="1000" placeholder="{{ trans('hams.revoke_reason') }}" aria-label="{{ trans('hams.revoke_reason') }}">
                                    <button type="submit" class="button danger">{{ trans('hams.revoke') }}</button>
                                </form>
                            </details>
                        @endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="8">{{ trans('hams.no_people') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>
</main>
@stop
