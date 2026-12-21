@props(['role', 'action', 'effect'])
{{-- Role change for one person (TI2-176): the button names the new role, the form says what changes and asks why. --}}
<details class="role-change">
    <summary class="button">{{ trans('hams.make_role.'.$role) }}</summary>
    <form method="POST" action="{{ $action }}" class="role-change-form">
        @csrf
        <input type="hidden" name="role" value="{{ $role }}">
        <p class="role-effect">{{ $effect }}</p>
        <label>{{ trans('hams.role_reason') }}
            <input type="text" name="reason" required maxlength="1000">
            <small class="hint">{{ trans('hams.role_reason_hint') }}</small>
        </label>
        <button type="submit" class="button primary">{{ trans('hams.change_role') }}</button>
    </form>
</details>
