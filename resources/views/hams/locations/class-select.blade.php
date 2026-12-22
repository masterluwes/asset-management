{{-- TI2-183: the room's class (Standard, Executive, ...); optional. $current is the room's class when editing. --}}
<label>{{ trans('hams/room-classes.room_class') }}
    <select name="room_class_id" @error('room_class_id') aria-invalid="true" @enderror>
        <option value="">{{ trans('hams/room-classes.no_class') }}</option>
        @foreach ($roomClasses as $classId => $className)
            <option value="{{ $classId }}" @selected((int) (is_scalar(old('room_class_id')) ? old('room_class_id') : ($current ?? $preview['room_class_id'] ?? 0)) === (int) $classId)>{{ $className }}</option>
        @endforeach
    </select>
    <small>{{ trans('hams/room-classes.room_class_hint') }}</small>
    @error('room_class_id')<span class="error">{{ $message }}</span>@enderror
</label>
