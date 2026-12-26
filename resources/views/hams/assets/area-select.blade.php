{{-- TI2-183: the part of the room the asset is in; empty means the usual area of its type. $current is the saved area. --}}
<label>{{ trans('hams/room-classes.area') }}
    <select name="area" @error('area') aria-invalid="true" @enderror>
        <option value="">{{ trans('hams/room-classes.area_usual') }}</option>
        @foreach (\App\Helpers\HamsRoomTypes::AREAS as $area)
            <option value="{{ $area }}" @selected(old('area', $current ?? null) === $area)>{{ trans('hams/room-classes.areas.'.$area) }}</option>
        @endforeach
    </select>
    @error('area')<span class="error">{{ $message }}</span>@enderror
</label>
