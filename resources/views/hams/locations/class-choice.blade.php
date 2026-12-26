{{-- TI2-183: the room type of new rooms: one of the property's, one of the usual ones while it has none, or a new one made
     with the room. $sent says this is the form that was refused. public/hams/properties.js hides what does not apply. --}}
@php
    $picked = $sent && is_scalar(old('room_class_id')) ? (string) old('room_class_id') : (string) ($preview['choice']['room_class_id'] ?? '');
    $offered = $roomClasses->isEmpty() ? $usualClasses : $roomClasses;
@endphp
<label data-guest-only>{{ trans('hams/room-classes.room_class') }}
    <select name="room_class_id" required data-type-picker @if ($sent && $errors->has('room_class_id')) aria-invalid="true" @endif>
        <option value="">{{ trans('hams/room-classes.choose') }}</option>
        @foreach ($offered as $value => $choice)
            <option value="{{ $value }}" @selected($picked === (string) $value)>{{ $choice->label }}</option>
        @endforeach
        <option value="new" @selected($picked === 'new')>{{ trans('hams/room-classes.new') }}</option>
    </select>
    @if ($roomClasses->isEmpty())<small>{{ trans('hams/room-classes.usual_hint') }}</small>@endif
    @if ($sent && $errors->has('room_class_id'))<span class="error">{{ $errors->first('room_class_id') }}</span>@endif
</label>
<div class="new-type" data-new-type>
    <label>{{ trans('hams/room-classes.new_name') }}
        <input name="new_type_name" maxlength="50" autocomplete="off" value="{{ $sent && is_string(old('new_type_name')) ? old('new_type_name') : ($preview['choice']['new_type_name'] ?? '') }}" @if ($sent && $errors->has('new_type_name')) aria-invalid="true" @endif>
        <small>{{ trans('hams/room-classes.name_hint') }}</small>
        @if ($sent && $errors->has('new_type_name'))<span class="error">{{ $errors->first('new_type_name') }}</span>@endif
    </label>
    @include('hams.locations.class-copy', ['ownClasses' => $roomClasses])
</div>
