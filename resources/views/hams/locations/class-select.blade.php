{{-- TI2-183: the room's class (Standard, Executive, ...); optional. $current is the room's class when editing; $sent says this is the form that was refused. --}}
<label>{{ trans('hams/room-classes.room_class') }}
    <select name="room_class_id" @if ($sent && $errors->has('room_class_id')) aria-invalid="true" @endif>
        <option value="">{{ trans('hams/room-classes.no_class') }}</option>
        @foreach ($roomClasses as $classId => $className)
            <option value="{{ $classId }}" @selected((int) ($sent && is_scalar(old('room_class_id')) ? old('room_class_id') : ($current ?? $preview['room_class_id'] ?? 0)) === (int) $classId)>{{ $className }}</option>
        @endforeach
    </select>
    <small>{{ trans('hams/room-classes.room_class_hint') }}</small>
    @if ($sent && $errors->has('room_class_id'))<span class="error">{{ $errors->first('room_class_id') }}</span>@endif
</label>
