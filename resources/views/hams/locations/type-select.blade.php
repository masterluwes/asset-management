{{-- The room's kind of space. public/hams/properties.js shows the room type only for a guest room. $current is the room's kind when editing. --}}
<label>{{ trans('hams/locations.room_type') }}
    <select name="type" required data-kind-picker @if (($sent ?? false) && $errors->has('type')) aria-invalid="true" @endif>
        @foreach (\App\Http\Controllers\HamsLocationController::ROOM_TYPES as $kind)
            <option value="{{ $kind }}" @selected((isset($current) && ! $sent ? $current : old('type', $current ?? $preview['type'] ?? 'guest_room')) === $kind)>{{ trans('hams/locations.types.'.$kind) }}</option>
        @endforeach
    </select>
    @if (($sent ?? false) && $errors->has('type'))<span class="error">{{ $errors->first('type') }}</span>@endif
</label>
