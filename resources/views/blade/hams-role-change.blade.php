@props(['role', 'action', 'effect', 'for', 'extra' => null])
{{-- Role change for one person (TI2-176): the button names the new role, the form says what changes and asks why.
     After a refused send, this person's form opens again with the typed reason and the problem next to the field. --}}
@php($returned = (string) old('for') === (string) $for && old('role') === $role)
<details class="role-change" name="action-{{ $for }}" @if ($returned) open @endif>
    <summary class="button">{{ trans('hams.make_role.'.$role) }}</summary>
    <form method="POST" action="{{ $action }}" class="role-change-form">
        @csrf
        <input type="hidden" name="for" value="{{ $for }}">
        <input type="hidden" name="role" value="{{ $role }}">
        <p class="role-effect">{{ $effect }}@if ($extra) {{ trans('hams.extra_work_ends', ['extra' => trans('hams.extra_work_options.'.$extra)]) }}@endif</p>
        <label>{{ trans('hams.role_reason') }}
            <input type="text" name="reason" required maxlength="1000" value="{{ $returned && is_string(old('reason')) ? old('reason') : '' }}">
            <small class="hint">{{ trans('hams.role_reason_hint') }}</small>
            @if ($returned)
                @foreach (['reason', 'role'] as $field)
                    @error($field)<span class="error">{{ $message }}</span>@enderror
                @endforeach
            @endif
        </label>
        <button type="submit" class="button primary">{{ trans('hams.change_role') }}</button>
    </form>
</details>
