{{-- Edit room: its kind of space, name, status and room type. $refused says whether this form was sent back. --}}
@php($roomSent = $refused('room-'.$room->id))
<x-hams-dialog id="edit-room-{{ $room->id }}" :title="trans('hams/locations.edit_room', ['number' => $room->hams_room_number])" :open="$roomSent">
    <form method="post" action="{{ route('hams.locations.rooms.update', $room->id) }}" class="property-fields">
        @csrf @method('PATCH')
        <input type="hidden" name="_form" value="room-{{ $room->id }}">
        @isset($from)<input type="hidden" name="from" value="{{ $from }}">@endisset
        <input type="hidden" name="floor_id" value="{{ $floor->id }}">
        @include('hams.locations.type-select', ['sent' => $roomSent, 'current' => $room->hams_room_type])
        <label>{{ trans('hams/locations.room_name') }}<input name="name" maxlength="100" value="{{ $roomSent && is_string(old('name')) ? old('name') : ($room->name === $room->hams_room_number ? '' : $room->name) }}" @if ($roomSent && $errors->has('name')) aria-invalid="true" @endif>
            <small>{{ trans('hams/locations.room_name_hint') }}</small>
            @if ($roomSent && $errors->has('name'))<span class="error">{{ $errors->first('name') }}</span>@endif</label>
        <label>{{ trans('hams/locations.status') }}
            <select name="status">
                <option value="in_service">{{ trans('hams/locations.in_service') }}</option>
                <option value="out_of_service" @selected($roomSent ? old('status') === 'out_of_service' : $room->hams_out_of_service)>{{ trans('hams/locations.out_of_service') }}</option>
            </select>
            <small>{{ trans('hams/locations.out_of_service_hint') }}</small>
            @if ($roomSent && $errors->has('status'))<span class="error">{{ $errors->first('status') }}</span>@endif
        </label>
        @include('hams.locations.class-select', ['current' => $room->hams_room_class_id, 'sent' => $roomSent])
        <x-hams-dialog-buttons :label="trans('hams/locations.save')" />
    </form>
</x-hams-dialog>
