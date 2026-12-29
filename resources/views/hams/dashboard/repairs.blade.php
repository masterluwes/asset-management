{{-- Maintenance: what waits for repair or is in repair, with the next step beside each asset. --}}
@php($toRepair = $dashboard['repair']->concat($dashboard['send'])->sortBy([fn ($a, $b) => (int) (bool) $b->started_at <=> (int) (bool) $a->started_at, fn ($a, $b) => (int) $b->urgent <=> (int) $a->urgent, fn ($a, $b) => ($a->since ?? '9') <=> ($b->since ?? '9')]))
<section class="panel" id="repairs">
    <header class="panel-head"><h2>{{ trans('hams/dashboard.repair_title') }}</h2></header>
    @if ($toRepair->isEmpty())
        <div class="empty"><strong>{{ trans('hams/dashboard.no_repairs') }}</strong><p>{{ trans('hams/dashboard.no_repairs_hint') }}</p></div>
    @else
        <table class="registry-table with-action" data-row-links>
            <thead><tr><th scope="col">{{ trans('hams/assets.room') }}</th><th scope="col">{{ trans('hams/assets.asset') }}</th><th scope="col">{{ trans('hams/repairs.wrong') }}</th><th scope="col">{{ trans('hams/repairs.waiting') }}</th><th><span class="sr-only">{{ trans('hams/dashboard.next_step') }}</span></th></tr></thead>
            <tbody>
                @foreach ($toRepair->take($rows * 2) as $asset)
                    <tr>
                        @include('hams.dashboard.asset-cells')
                        <td class="registry-days">{{ \App\Helpers\HamsRepairs::days($asset->since) ?? '—' }}</td>
                        <td class="registry-action">
                            @if ($asset->started_at)
                                <a class="button" href="{{ route('hams.assets.show', ['asset' => $asset->id, 'fixed' => 1]) }}">{{ trans('hams/repairs.fixed') }}<span class="sr-only"> {{ $asset->asset_tag }}</span></a>
                            @else
                                <form method="post" action="{{ route('hams.assets.start', $asset->id) }}">@csrf<button class="button">{{ trans('hams/repairs.start') }}<span class="sr-only"> {{ $asset->asset_tag }}</span></button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($toRepair->count() > $rows * 2)<p class="pad"><a href="{{ $list('send') }}">{{ trans('hams/dashboard.see_all', ['count' => number_format($dashboard['send']->count())]) }}: {{ trans('hams/repairs.states.send') }}</a></p>@endif
    @endif
</section>
