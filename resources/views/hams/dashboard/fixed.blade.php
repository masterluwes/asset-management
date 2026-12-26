{{-- Fixed by Maintenance; the Property Admin puts them back in use. --}}
<section class="panel">
    <header class="panel-head"><h2>{{ trans('hams/repairs.ready') }}</h2></header>
    <ul class="day-list">
        @foreach ($dashboard['fixed'] as $asset)
            <li>
                <div><a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->room ? trans('hams/dashboard.room').' '.$asset->room.', ' : '' }}{{ $asset->name ?: $asset->model }}</a>
                    <small>{{ trans('hams/repairs.fixed_by', ['name' => $asset->fixed_by_name, 'date' => \App\Helpers\HamsTime::date($asset->fixed_at)]) }}{{ $asset->fixed_note ? '. '.$asset->fixed_note : '' }}</small></div>
                <form method="post" action="{{ route('hams.assets.back', $asset->id) }}">@csrf<button class="button">{{ trans('hams/repairs.back') }}<span class="sr-only"> {{ $asset->asset_tag }}</span></button></form>
            </li>
        @endforeach
    </ul>
</section>
