{{-- Assets found defective and not sent for repair yet; ticked ones are sent together. --}}
<section class="panel">
    <header class="panel-head"><h2>{{ trans('hams/repairs.states.send') }}</h2>@if ($dashboard['send']->isNotEmpty())<a href="{{ $list('send') }}">{{ trans('hams/dashboard.see_all', ['count' => number_format($dashboard['send']->count())]) }}</a>@endif</header>
    @if ($dashboard['send']->isEmpty())
        <div class="empty"><strong>{{ trans('hams/dashboard.none_waiting') }}</strong><p>{{ trans('hams/dashboard.send_hint') }}</p></div>
    @else
        <table class="registry-table" data-row-links>
            <thead><tr>
                <th class="tick"><input type="checkbox" data-tick-all form="registry-ticked" aria-label="{{ trans('hams/repairs.tick_all') }}"></th>
                <th scope="col">{{ trans('hams/assets.room') }}</th><th scope="col">{{ trans('hams/assets.asset') }}</th><th scope="col">{{ trans('hams/repairs.wrong') }}</th><th scope="col">{{ trans('hams/repairs.waiting') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($dashboard['send']->take($rows) as $asset)
                    <tr>
                        <td class="tick"><input type="checkbox" name="ids[]" value="{{ $asset->id }}" form="registry-ticked" data-state="send" aria-label="{{ trans('hams/repairs.tick', ['tag' => $asset->asset_tag]) }}"></td>
                        @include('hams.dashboard.asset-cells')
                        <td @class(['registry-days', 'long' => $asset->since && \App\Helpers\HamsRepairs::dayCount($asset->since) >= 14])>{{ \App\Helpers\HamsRepairs::days($asset->since) ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
