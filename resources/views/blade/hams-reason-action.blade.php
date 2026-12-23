@props(['label', 'action', 'reasonLabel', 'for', 'danger' => false])
{{-- One action in a person's menu that only needs a reason: revoke or restore (TI2-190). --}}
<details class="role-change" name="action-{{ $for }}">
    <summary @class(['button', 'revoke' => $danger])>{{ $label }}</summary>
    <form method="POST" action="{{ $action }}" class="role-change-form">
        @csrf
        <label>{{ $reasonLabel }}
            <input type="text" name="reason" required maxlength="1000">
        </label>
        <button type="submit" @class(['button', $danger ? 'danger' : 'primary'])>{{ $label }}</button>
    </form>
</details>
