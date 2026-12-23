@props(['action', 'departments', 'current' => null, 'noDepartment', 'for', 'hint' => null])
{{-- Department of one person (TI2-177): the property's active departments, plus the current one if it was switched off.
     After a refused send, this person's form opens again with the problem next to the field. --}}
@php($returned = (string) old('for') === (string) $for && old('department_id', false) !== false)
<details class="role-change" name="action-{{ $for }}" @if ($returned) open @endif>
    <summary class="button">{{ trans('hams.department') }}</summary>
    <form method="POST" action="{{ $action }}" class="role-change-form">
        @csrf
        <input type="hidden" name="for" value="{{ $for }}">
        <label>{{ trans('hams.department') }}
            <select name="department_id">
                <option value="">{{ $noDepartment }}</option>
                @if ($current && ! $departments->contains('id', $current->id))
                    <option value="{{ $current->id }}" selected>{{ $current->name }}</option>
                @endif
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected($current?->id == $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
            <small class="hint">{{ $hint ?? trans('hams.department_hint') }}</small>
            @if ($returned)
                @error('department_id')<span class="error">{{ $message }}</span>@enderror
            @endif
        </label>
        <button type="submit" class="button primary">{{ trans('hams.save_department') }}</button>
    </form>
</details>
