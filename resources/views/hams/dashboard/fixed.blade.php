{{-- Fixed by Maintenance; Staff check them on the asset's page: back in use, or still broken. --}}
<section class="panel">
    <header class="panel-head"><h2>{{ trans('hams/repairs.ready') }}</h2></header>
    <ul class="day-list">
        @foreach ($dashboard['fixed'] as $asset)
            <li>
                <div><a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->room ? trans('hams/dashboard.room').' '.$asset->room.', ' : '' }}{{ $asset->name ?: $asset->model }}</a>
                    <small>{{ trans('hams/repairs.fixed_by', ['name' => $asset->fixed_by_name, 'date' => \App\Helpers\HamsTime::date($asset->fixed_at)]) }}{{ $asset->fixed_note ? '. '.$asset->fixed_note : '' }}</small></div>
                <a class="button" href="{{ route('hams.assets.show', $asset->id) }}">{{ trans('hams/repairs.check') }}<span class="sr-only"> {{ $asset->asset_tag }}</span></a>
            </li>
        @endforeach
    </ul>
</section>
