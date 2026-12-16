{{-- Floor narrows the room list (public/hams/properties.js); only the property's own rooms are offered. --}}
<div class="formgrid">
    <label>{{ trans('hams/assets.floor') }}
        <select data-floor-picker>
            <option value="">{{ trans('hams/assets.any_floor') }}</option>
            @foreach ($floors as $floor)
                <option value="{{ $floor->id }}">{{ $floor->name }}</option>
            @endforeach
        </select>
    </label>
    <label>{{ trans('hams/assets.room') }}
        <select name="room_id" data-room-picker required @error('room_id') aria-invalid="true" @enderror>
            <option value="">{{ trans('hams/assets.choose_room') }}</option>
            @foreach ($rooms as $room)
                @continue((int) $room->id === (int) $current)
                <option value="{{ $room->id }}" data-floor="{{ $room->parent_id }}" @selected((int) old('room_id') === (int) $room->id)>{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ' · '.$room->name : '' }}{{ $room->hams_out_of_service ? ' ('.trans('hams/locations.out_of_service').')' : '' }}</option>
            @endforeach
        </select>
        @error('room_id')<span class="error">{{ $message }}</span>@enderror
    </label>
</div>
