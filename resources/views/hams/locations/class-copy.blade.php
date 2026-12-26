{{-- TI2-183: what a new room type starts with: the contents of another type, with or without the kitchen. --}}
@php($copied = $sent && is_scalar(old('new_type_copy')) ? (string) old('new_type_copy') : (string) ($preview['choice']['new_type_copy'] ?? ''))
<label>{{ trans('hams/room-classes.copy') }}
    <select name="new_type_copy" data-copy-picker @if ($sent && $errors->has('new_type_copy')) aria-invalid="true" @endif>
        <option value="">{{ trans('hams/room-classes.copy_none') }}</option>
        @include('hams.locations.class-copy-options')
    </select>
    <small>{{ trans('hams/room-classes.copy_hint') }}</small>
    @if ($sent && $errors->has('new_type_copy'))<span class="error">{{ $errors->first('new_type_copy') }}</span>@endif
</label>
<label class="room-choice"><input type="checkbox" name="new_type_kitchen" value="1" data-kitchen @checked($sent ? old('new_type_kitchen') : ($preview['choice']['new_type_kitchen'] ?? false))>
    <span>{{ trans('hams/room-classes.kitchen') }} <small>{{ trans('hams/room-classes.kitchen_hint') }}</small></span></label>
