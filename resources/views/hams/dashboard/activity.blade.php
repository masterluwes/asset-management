{{-- The latest asset changes and inspections; "New" since this user last opened this tab. --}}
<section class="panel">
    <header class="panel-head"><h2>{{ trans('hams/dashboard.activity_title') }}</h2><a href="{{ route('hams.history.index') }}">{{ trans('hams/dashboard.all_history') }}</a></header>
    @if ($activity->isEmpty())
        <div class="empty"><strong>{{ trans('hams/dashboard.no_activity') }}</strong></div>
    @else
        <ul class="day-list">
            @foreach ($activity as $item)
                @php($to = $item->asset_id ? route('hams.assets.show', $item->asset_id) : ($canInspect ? route('hams.inspections.show', $item->inspection_id) : null))
                <li><div>@if ($to)<a href="{{ $to }}">@endif{{ trans('hams/dashboard.activity.'.$item->action, ['name' => $item->actor_name, 'subject' => $item->subject]) }}@if ($to)</a>@endif
                    @if ($item->isNew)<span class="new-mark">{{ trans('hams/dashboard.new') }}</span>@endif</div>
                    <span>{{ \App\Helpers\HamsTime::dateTime($item->created_at) }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
