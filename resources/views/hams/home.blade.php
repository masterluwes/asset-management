@php
    $canList = !request()->attributes->get('hamsManaged') && auth()->user()->can('index', \App\Models\Asset::class);
    $assetUrl = route($canList ? 'hardware.index' : 'view-assets');
    $totals = [
        [$canList ? trans('general.assets') : trans('general.hams_assigned'), $assetCount, $assetUrl, 'violet'],
        [trans('general.locations'), $locationCount, route('locations.index'), 'teal'],
        [trans('general.maintenances'), $maintenanceCount, route('maintenances.index'), 'amber'],
        [trans('general.users'), $userCount, route('users.index'), 'blue'],
    ];
@endphp
@if ($canList)
    <div class="metrics live-totals">
        @foreach ($totals as [$label, $total, $url, $tone])
            @if ($total !== null)
                <a class="metric" href="{{ $url }}">
                    <span class="metric-heading"><span class="tile {{ $tone }}"></span>{{ $label }}</span>
                    <span class="metric-value"><strong>{{ number_format($total) }}</strong><i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                </a>
            @endif
        @endforeach
    </div>
@endif
<section class="panel live-inventory">
    <header class="panel-head">
        <h2>{{ trans($canList ? 'general.hams_recent' : 'general.hams_assigned') }}</h2>
        @unless (request()->attributes->get('hamsManaged'))
            <a href="{{ $assetUrl }}">{{ trans('general.view_all') }}</a>
        @endunless
    </header>
    @if ($recentAssets->isEmpty())
        <div class="empty">
            <strong>{{ trans('general.hams_no_assets') }}</strong>
            @if ($canList && auth()->user()->can('create', \App\Models\Asset::class))
                <a class="button primary" href="{{ route('hardware.create') }}">{{ trans('general.hams_add_asset') }}</a>
            @endif
        </div>
    @else
        <table class="sample-table">
            <thead><tr>
                <th scope="col">{{ trans('general.asset_tag') }}</th>
                <th scope="col">{{ trans('general.name') }}</th>
                <th scope="col">{{ trans('general.updated_at') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($recentAssets as $asset)
                    <tr>
                        <td data-label="{{ trans('general.asset_tag') }}">
                            @if ($canList && auth()->user()->can('view', $asset))
                                <a href="{{ route('hardware.show', $asset) }}">{{ $asset->asset_tag }}</a>
                            @else
                                {{ $asset->asset_tag }}
                            @endif
                        </td>
                        <td data-label="{{ trans('general.name') }}">{{ $asset->name ?: $asset->model?->name }}</td>
                        <td data-label="{{ trans('general.updated_at') }}">{{ \App\Helpers\HamsTime::dateTime($asset->updated_at) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
