{{-- The heading of every asset tab (TI2-33): the name people recognise first, with the tag, room and status under it. --}}
@section('title', $asset->name ?: ($asset->model ?: $asset->asset_tag))
@section('subtitle')
    <span class="asset-tag">{{ $asset->asset_tag }}</span>
    <span>{{ $asset->room ? (ctype_digit((string) $asset->floor) ? trans('hams/assets.floor_label', ['floor' => $asset->floor]) : $asset->floor).' · '.trans('hams/assets.room_label', ['room' => $asset->room]) : trans('hams/assets.not_placed') }}</span>
    <x-hams-asset-status :asset="$asset" />
@endsection
