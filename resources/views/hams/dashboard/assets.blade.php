{{-- A short list of the assets in one state, by room. --}}
<section class="panel">
    <header class="panel-head"><h2>{{ $title }}</h2>@if ($dashboard[$state]->isNotEmpty())<a href="{{ $list($state) }}">{{ trans('hams/dashboard.see_all', ['count' => number_format($dashboard[$state]->count())]) }}</a>@endif</header>
    @if ($dashboard[$state]->isEmpty())
        <p class="pad">{{ $none }}</p>
    @else
        <ul class="day-list">
            @foreach ($dashboard[$state]->take(5) as $asset)
                <li><div><a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->room ? trans('hams/dashboard.room').' '.$asset->room : trans('hams/assets.not_placed') }}</a>
                    <small>{{ $asset->name ?: $asset->model }}{{ $state === 'send' && ($asset->problem ?: $asset->condition_note) ? ': '.\Illuminate\Support\Str::limit($asset->problem ?: $asset->condition_note, 60) : '' }}</small></div>
                    <span>{{ \App\Helpers\HamsRepairs::days($asset->since) }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
