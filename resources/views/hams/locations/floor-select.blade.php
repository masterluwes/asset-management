<label>{{ trans('hams/locations.floor') }}
    <select name="floor_id" required>
        @foreach ($floors as $choice)
            <option value="{{ $choice->id }}" @selected((int) old('floor_id', $preview['floor']->id ?? 0) === (int) $choice->id)>{{ $choice->name }}</option>
        @endforeach
    </select>
</label>
