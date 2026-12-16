<label>{{ trans('hams/locations.room_type') }}
    <select name="type" required>
        @foreach (\App\Http\Controllers\HamsLocationController::ROOM_TYPES as $type)
            <option value="{{ $type }}" @selected(old('type', $preview['type'] ?? 'guest_room') === $type)>{{ trans('hams/locations.types.'.$type) }}</option>
        @endforeach
    </select>
</label>
