{{-- Property Admin dashboard: every figure comes from BuildPropertyDashboardAction. --}}
@php
    $statusTone = fn ($status, $index) => $status->archived ? 'red' : ($status->pending ? 'blue' : (! $status->deployable ? 'amber' : ($index === 0 ? 'teal' : 'mint')));
    // Links only to what the Property Admin role may do (TI2-179).
    $canInspect = auth()->user()->hamsCan('inspect_rooms');
    $activityIcon = ['inspected' => 'clipboard-check', 'registered' => 'plus', 'retired' => 'archive', 'moved' => 'exchange-alt', 'file_added' => 'paperclip'];
@endphp
<div class="property-dashboard">
    <div class="dash-intro">
        <p>{{ trans('hams/dashboard.intro', ['date' => \App\Helpers\HamsTime::local(now())->format('l, F j'), 'property' => $dashboard['property']->name]) }}</p>
        <div class="dash-actions">
            @if ($canInspect)<a class="button" href="{{ route('hams.inspections.index') }}"><i class="fas fa-clipboard-check" aria-hidden="true"></i>{{ trans('hams/dashboard.inspect_room') }}</a>@endif
            @if (auth()->user()->hamsCan('manage_assets'))<a class="button primary" href="{{ route('hams.assets.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/dashboard.register_asset') }}</a>@endif
        </div>
    </div>

    <section class="dash-kpis">
        <a class="dash-kpi" href="{{ route('hams.assets.index') }}">
            <span class="dash-kpi-top"><span class="dash-icon teal"><i class="fas fa-cube" aria-hidden="true"></i></span>{{ trans('hams/dashboard.assets') }}</span>
            <strong>{{ number_format($dashboard['assetCount']) }}</strong>
            <small>@if ($dashboard['assetsThisMonth'])<span class="good">{{ trans('hams/dashboard.assets_this_month', ['count' => number_format($dashboard['assetsThisMonth'])]) }}</span>@else{{ trans('hams/dashboard.assets_this_month', ['count' => 0]) }}@endif</small>
        </a>
        <a class="dash-kpi" @if ($canInspect) href="{{ route('hams.inspections.index', ['due' => 1]).'#rooms-due' }}" @endif>
            <span class="dash-kpi-top"><span class="dash-icon amber"><i class="fas fa-door-closed" aria-hidden="true"></i></span>{{ trans('hams/dashboard.rooms_due') }}</span>
            <strong>{{ number_format($dashboard['dueCount']) }}</strong>
            <small>@if ($dashboard['overdueCount'])<span class="warn">{{ trans('hams/dashboard.overdue', ['count' => $dashboard['overdueCount']]) }}</span> · @endif{{ trans('hams/dashboard.rooms_total', ['count' => number_format($dashboard['roomCount'])]) }}</small>
        </a>
        <a class="dash-kpi" href="{{ route('hams.assets.index', ['condition' => 'open_defects']) }}">
            <span class="dash-kpi-top"><span class="dash-icon red"><i class="fas fa-flag" aria-hidden="true"></i></span>{{ trans('hams/dashboard.open_defects') }}</span>
            <strong>{{ number_format($dashboard['defectCount']) }}</strong>
            <small>@if ($dashboard['oldestDefectAt'])<span class="bad">{{ trans('hams/dashboard.oldest_defect', ['age' => \Illuminate\Support\Carbon::parse($dashboard['oldestDefectAt'])->diffForHumans(null, true)]) }}</span>@else{{ trans('hams/dashboard.no_defects') }}@endif</small>
        </a>
        <a class="dash-kpi" href="{{ route('hams.assets.index', array_filter(['status' => $dashboard['inRepairStatusId']])) }}">
            <span class="dash-kpi-top"><span class="dash-icon blue"><i class="fas fa-wrench" aria-hidden="true"></i></span>{{ trans('hams/dashboard.in_repair') }}</span>
            <strong>{{ number_format($dashboard['inRepairCount']) }}</strong>
            <small>{{ trans('hams/dashboard.in_repair_hint') }}</small>
        </a>
    </section>

    <section class="dash-grid">
        <div class="panel">
            <header class="panel-head">
                <h2>{{ trans('hams/dashboard.due_title') }}</h2>
                @if ($canInspect)<a href="{{ route('hams.inspections.index', ['due' => 1]).'#rooms-due' }}">{{ trans('hams/dashboard.view_all') }}</a>@endif
            </header>
            @if ($dashboard['roomCount'] === 0)
                <div class="empty"><strong>{{ trans('hams/dashboard.no_rooms') }}</strong>@if (auth()->user()->hamsCan('manage_rooms'))<a href="{{ route('hams.locations.index') }}">{{ trans('hams/dashboard.add_rooms') }}</a>@endif</div>
            @elseif ($dashboard['dueRooms']->isEmpty())
                <div class="empty"><strong>{{ trans('hams/dashboard.no_rooms_due') }}</strong></div>
            @else
                <table class="sample-table">
                    <thead><tr>
                        <th scope="col">{{ trans('hams/dashboard.room') }}</th>
                        <th scope="col">{{ trans('hams/dashboard.last_inspected') }}</th>
                        <th scope="col">{{ trans('hams/dashboard.status') }}</th>
                        <th scope="col"><span class="sr-only">{{ trans('hams/dashboard.inspect') }}</span></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($dashboard['dueRooms'] as $room)
                            <tr>
                                <td data-label="{{ trans('hams/dashboard.room') }}"><b>{{ trans('hams/dashboard.room') }} {{ $room->hams_room_number }}</b><small>{{ collect([$room->floor, $room->name === $room->hams_room_number ? null : $room->name])->filter()->implode(' · ') }}</small></td>
                                <td data-label="{{ trans('hams/dashboard.last_inspected') }}">{{ $room->last_inspected_at?->diffForHumans() ?? trans('hams/dashboard.never') }}</td>
                                <td data-label="{{ trans('hams/dashboard.status') }}">
                                    <span class="dash-pill {{ $room->last_inspected_at ? 'red' : 'amber' }}">{{ $room->last_inspected_at ? trans('hams/dashboard.status_overdue') : trans('hams/dashboard.not_inspected') }}</span>
                                </td>
                                {{-- Opening a checklist is a POST, as on the room list. --}}
                                <td>@if ($canInspect)<form method="POST" action="{{ route('hams.inspections.open', $room->id) }}">@csrf<button class="link-button">{{ trans('hams/dashboard.inspect') }}</button></form>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="dash-stack">
            <div class="panel">
                <header class="panel-head"><h2>{{ trans('hams/dashboard.condition_title') }}</h2></header>
                @if ($dashboard['statuses']->isEmpty())
                    <div class="empty"><strong>{{ trans('hams/dashboard.no_assets') }}</strong></div>
                @else
                    <div class="dash-condition">
                        <div class="dash-bar" aria-hidden="true">
                            @foreach ($dashboard['statuses'] as $status)
                                <i class="{{ $statusTone($status, $loop->index) }}" style="flex: {{ $status->total }}"></i>
                            @endforeach
                        </div>
                        <ul class="dash-legend">
                            @foreach ($dashboard['statuses'] as $status)
                                <li><i class="{{ $statusTone($status, $loop->index) }}"></i>{{ $status->name }}<b>{{ number_format($status->total) }}</b></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
            <div class="panel">
                <header class="panel-head">
                    <h2>{{ trans('hams/dashboard.activity_title') }}</h2>
                    <a href="{{ route('hams.history.index') }}">{{ trans('hams/dashboard.history') }}</a>
                </header>
                @if ($dashboard['activity']->isEmpty())
                    <div class="empty"><strong>{{ trans('hams/dashboard.no_activity') }}</strong></div>
                @else
                    <ul class="dash-feed">
                        @foreach ($dashboard['activity'] as $item)
                            <li>
                                <span class="dash-icon {{ $item->action === 'inspected' ? 'teal' : ($item->action === 'retired' ? 'red' : 'blue') }}"><i class="fas fa-{{ $activityIcon[$item->action] ?? 'pen' }}" aria-hidden="true"></i></span>
                                <div>
                                    <p>{{ trans('hams/dashboard.activity.'.$item->action, ['name' => $item->actor_name, 'subject' => $item->subject]) }}</p>
                                    <small>{{ \Illuminate\Support\Carbon::parse($item->created_at)->diffForHumans() }}</small>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>
</div>
