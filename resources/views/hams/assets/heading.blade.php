{{-- The heading of every asset tab (TI2-33): the name people recognise first, with where it is, its tag and its status under it.
     The Overview leaves the badge out when the problem block right below says the same. --}}
@section('title', $asset->name ?: ($asset->model ?: $asset->asset_tag))
@section('subtitle')
    @if ($asset->room)
        <strong>{{ trans('hams/assets.room_label', ['room' => $asset->room]) }}</strong> &middot;
        <span>{{ ctype_digit((string) $asset->floor) ? trans('hams/assets.floor_label', ['floor' => $asset->floor]) : $asset->floor }}</span> &middot;
    @else
        <strong>{{ trans('hams/assets.not_placed') }}</strong> &middot;
    @endif
    <span class="asset-tag">{{ $asset->asset_tag }}</span>
    @unless (request()->routeIs('hams.assets.show') && ! $asset->retired && in_array($asset->condition, ['defective', 'missing'], true))
        <x-hams-asset-badge :asset="$asset" />
    @endunless
@endsection
