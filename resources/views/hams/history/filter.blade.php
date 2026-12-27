@if ($options[$list]->isNotEmpty())
    <label>{{ $filter === 'room' ? trans('hams.history.room_label') : trans('hams.history.'.$filter) }}
        <select name="{{ $filter }}">
            <option value="">{{ trans('hams.history.any') }}</option>
            @foreach ($options[$list] as $value => $label)
                <option value="{{ $value }}" @selected((string) ($filters[$filter] ?? '') === (string) $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
@endif
