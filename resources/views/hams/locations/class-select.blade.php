{{-- TI2-183: the room type (Standard, Executive, ...) of a room being edited. $current is the room's type; $sent says this is the form that was refused.
     A guest room from before room types may stay without one, so only a room that has a type must keep one. --}}
<label data-guest-only>{{ trans('hams/room-classes.room_class') }}
    <select name="room_class_id" @if ($sent && $errors->has('room_class_id')) aria-invalid="true" @endif>
        @unless ($current)<option value="">{{ trans('hams/room-classes.no_class') }}</option>@endunless
        @foreach ($roomClasses as $classId => $choice)
            <option value="{{ $classId }}" @selected((int) ($sent && is_scalar(old('room_class_id')) ? old('room_class_id') : $current) === (int) $classId)>{{ $choice->label }}</option>
        @endforeach
    </select>
    <small>{{ trans('hams/room-classes.room_class_hint') }}</small>
    @if ($sent && $errors->has('room_class_id'))<span class="error">{{ $errors->first('room_class_id') }}</span>@endif
</label>
