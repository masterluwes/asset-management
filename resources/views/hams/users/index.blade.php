{{-- Property Admin users and permissions screen: only the Staff and Maintenance Personnel of their own property. --}}
@extends('layouts.hams')

@section('title', trans('hams.users_and_permissions'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
@endpush

@section('content')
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
        <form method="POST" action="{{ route('hams.users.store') }}">
            @csrf
            {{-- Refill only plain text after a failed invite: a crafted request can send any field as a list. --}}
            @php($oldText = fn (string $field) => is_string(old($field)) ? old($field) : '')
            <div class="formgrid">
                <label>{{ trans('hams.first_name') }}
                    <input type="text" name="first_name" value="{{ $oldText('first_name') }}" required maxlength="191">
                </label>
                <label>{{ trans('hams.last_name') }}
                    <input type="text" name="last_name" value="{{ $oldText('last_name') }}" maxlength="191">
                </label>
                <label>{{ trans('hams.email') }}
                    <input type="email" name="email" value="{{ $oldText('email') }}" required maxlength="191" autocomplete="off">
                </label>
                <label>{{ trans('hams.role') }}
                    <select name="role" required>
                        @foreach (['staff', 'maintenance'] as $role)
                            <option value="{{ $role }}" @selected(old('role', 'staff') === $role)>{{ trans('hams.roles.'.$role) }}</option>
                        @endforeach
                    </select>
                </label>
                <fieldset class="permission-list">
                    <legend>{{ trans('hams.extra_permissions') }}</legend>
                    @foreach (trans('hams.permissions') as $key => $label)
                        <label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, (array) old('permissions', []), true))> {{ $label }}</label>
                    @endforeach
                </fieldset>
            </div>
            <div class="footer">
                <small>{{ trans('hams.invite_person_help') }}</small>
                <button type="submit" class="button primary">{{ trans('hams.send_invite') }}</button>
            </div>
        </form>
    </section>

    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams.people') }}</h2></header>
        <table class="sample-table">
            <thead>
                <tr>
                    <th>{{ trans('hams.name') }}</th>
                    <th>{{ trans('hams.email') }}</th>
                    <th>{{ trans('hams.role') }}</th>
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
                        <small class="base-right">{{ trans('hams.base_rights.'.$account->hamsRole()) }}</small>
                    </td>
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
                                    <button type="submit" class="button primary">{{ trans('hams.save_permissions') }}</button>
                                </form>
                            </details>
                            @if ($status === 'invited')
                                <form method="POST" action="{{ route('hams.users.resend', $account) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="button">{{ trans('hams.resend_invite') }}</button>
                                </form>
                            @endif
                            <details class="role-change">
                                <summary class="button">{{ trans('hams.revoke') }}</summary>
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
                <tr><td colspan="7">{{ trans('hams.no_people') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</main>
@stop
