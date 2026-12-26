{{-- The dashboard of a Property Admin, Staff or Maintenance Personnel account: every figure comes from BuildPropertyDashboardAction. --}}
@php
    $statusTone = fn ($status, $index) => $status->archived ? 'red' : ($status->pending ? 'blue' : (! $status->deployable ? 'amber' : ($index === 0 ? 'teal' : 'mint')));
    // Links only to what the Property Admin role may do (TI2-179).
    $user = auth()->user();
    $canInspect = $user->hamsCan('inspect_rooms');
    $canRegister = $user->hamsCan('manage_assets');
    $isPropertyAdmin = $user->hamsRole() === 'property';
    // Property Admins have the registry; everyone else has the same list of the assets placed in rooms.
    $assetList = $isPropertyAdmin ? 'hams.assets.index' : 'hams.assets.rooms';
    $showDue = $isPropertyAdmin || $canInspect;
    $showRepairs = $user->hasHamsAccess(['maintenance']);
    $showActivity = $user->hasHamsAccess(['property', 'staff']);
    $place = fn ($asset) => $asset->room ? collect([trans('hams/dashboard.room').' '.$asset->room, $asset->floor])->filter()->implode(' · ') : trans('hams/dashboard.no_place');
    $activityIcon = ['inspected' => 'clipboard-check', 'registered' => 'plus', 'retired' => 'archive', 'moved' => 'exchange-alt', 'file_added' => 'paperclip'];
@endphp
<div class="property-dashboard">
    @include('hams.partials.setup-steps', ['step' => null])
    <div class="dash-intro">
        <p>{{ trans('hams/dashboard.intro', ['date' => \App\Helpers\HamsTime::local(now())->format('l, F j'), 'property' => $dashboard['property']->name]) }}</p>
        <div class="dash-actions">
            @unless ($isPropertyAdmin)<a class="button{{ $canInspect || $canRegister ? '' : ' primary' }}" href="{{ route($assetList) }}"><i class="fas fa-search" aria-hidden="true"></i>{{ trans('hams/dashboard.find_asset') }}</a>@endunless
            @if ($canInspect)<a class="button{{ $canRegister ? '' : ' primary' }}" href="{{ route('hams.inspections.index') }}"><i class="fas fa-clipboard-check" aria-hidden="true"></i>{{ trans('hams/dashboard.inspect_room') }}</a>@endif
            @if ($canRegister)<a class="button primary" href="{{ route('hams.assets.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/dashboard.register_asset') }}</a>@endif
        </div>
    </div>

    <section class="dash-kpis">
        <a class="dash-kpi" href="{{ route($assetList) }}">
            <span class="dash-kpi-top"><span class="dash-icon teal"><i class="fas fa-cube" aria-hidden="true"></i></span>{{ trans('hams/dashboard.assets') }}</span>
            <strong>{{ number_format($dashboard['assetCount']) }}</strong>
            <small>@if (! $isPropertyAdmin){{ trans('hams/dashboard.assets_in_rooms') }}@elseif ($dashboard['assetsThisMonth'])<span class="good">{{ trans('hams/dashboard.assets_this_month', ['count' => number_format($dashboard['assetsThisMonth'])]) }}</span>@else{{ trans('hams/dashboard.assets_this_month', ['count' => 0]) }}@endif</small>
        </a>
        @if ($showDue)
        <a class="dash-kpi" @if ($canInspect) href="{{ route('hams.inspections.index', ['due' => 1]).'#rooms-due' }}" @endif>
            <span class="dash-kpi-top"><span class="dash-icon amber"><i class="fas fa-door-closed" aria-hidden="true"></i></span>{{ trans('hams/dashboard.rooms_due') }}</span>
            <strong>{{ number_format($dashboard['dueCount']) }}</strong>
            <small>@if ($dashboard['overdueCount'])<span class="warn">{{ trans('hams/dashboard.overdue', ['count' => $dashboard['overdueCount']]) }}</span> · @endif{{ trans('hams/dashboard.rooms_total', ['count' => number_format($dashboard['roomCount'])]) }}</small>
        </a>
        @else
        <a class="dash-kpi" href="{{ route('hams.locations.index') }}">
            <span class="dash-kpi-top"><span class="dash-icon amber"><i class="fas fa-door-closed" aria-hidden="true"></i></span>{{ trans('hams/dashboard.rooms') }}</span>
            <strong>{{ number_format($dashboard['roomCount']) }}</strong>
            <small>{{ trans('hams/dashboard.rooms_hint') }}</small>
        </a>
        @endif
        <a class="dash-kpi" href="{{ route($assetList, ['condition' => 'open_defects']) }}">
            <span class="dash-kpi-top"><span class="dash-icon red"><i class="fas fa-flag" aria-hidden="true"></i></span>{{ trans('hams/dashboard.open_defects') }}</span>
            <strong>{{ number_format($dashboard['defectCount']) }}</strong>
            <small>@if ($dashboard['oldestDefectAt'])<span class="bad">{{ trans('hams/dashboard.oldest_defect', ['age' => \Illuminate\Support\Carbon::parse($dashboard['oldestDefectAt'])->diffForHumans(null, true)]) }}</span>@else{{ trans('hams/dashboard.no_defects') }}@endif</small>
        </a>
        <a class="dash-kpi" href="{{ route($assetList, array_filter(['status' => $dashboard['inRepairStatusId']])) }}">
            <span class="dash-kpi-top"><span class="dash-icon blue"><i class="fas fa-wrench" aria-hidden="true"></i></span>{{ trans('hams/dashboard.in_repair') }}</span>
            <strong>{{ number_format($dashboard['inRepairCount']) }}</strong>
            <small>{{ trans('hams/dashboard.in_repair_hint') }}</small>
        </a>
    </section>

    <section class="dash-grid">
        <div class="dash-stack">
        @if ($showRepairs)
        <div class="panel" id="repairs">
            <header class="panel-head">
                <h2>{{ trans('hams/dashboard.repair_title') }}</h2>
                @if ($dashboard['inRepairCount'])<a class="button small" href="{{ route($assetList, array_filter(['status' => $dashboard['inRepairStatusId']])) }}">{{ trans('hams/dashboard.view_all') }}</a>@endif
            </header>
            @if ($dashboard['repairAssets']->isEmpty())
                <div class="empty"><strong>{{ trans('hams/dashboard.no_repairs') }}</strong><p>{{ trans('hams/dashboard.no_repairs_hint') }}</p></div>
            @else
                <table class="sample-table">
                    <thead><tr>
                        <th scope="col">{{ trans('hams/dashboard.asset') }}</th>
                        <th scope="col">{{ trans('hams/dashboard.room') }}</th>
                        <th scope="col"><span class="sr-only">{{ trans('hams/dashboard.open_asset') }}</span></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($dashboard['repairAssets'] as $asset)
                            <tr>
                                <td data-label="{{ trans('hams/dashboard.asset') }}"><b>{{ $asset->name ?: $asset->model }}</b><small>{{ $asset->asset_tag }}</small></td>
                                <td data-label="{{ trans('hams/dashboard.room') }}">{{ $place($asset) }}</td>
                                <td class="actions-cell"><a class="button small" href="{{ route('hams.assets.show', $asset->id) }}" aria-label="{{ trans('hams/dashboard.open_asset') }} {{ $asset->asset_tag }}">{{ trans('hams/dashboard.open_asset') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        @endif
        @if ($showDue)
        <div class="panel">
            <header class="panel-head">
                <h2>{{ trans('hams/dashboard.due_title') }}</h2>
                @if ($canInspect)<a class="button small" href="{{ route('hams.inspections.index', ['due' => 1]).'#rooms-due' }}">{{ trans('hams/dashboard.view_all') }}</a>@endif
            </header>
            @if ($dashboard['roomCount'] === 0)
                <div class="empty"><strong>{{ trans('hams/dashboard.no_rooms') }}</strong>@if (auth()->user()->hamsCan('manage_rooms'))<a class="button primary" href="{{ route('hams.locations.index') }}">{{ trans('hams/dashboard.add_rooms') }}</a>@endif</div>
            @elseif ($dashboard['dueRooms']->isEmpty())
                <div class="empty"><strong>{{ trans($dashboard['nothingToInspect'] ? 'hams/inspections.no_assets_yet' : 'hams/dashboard.no_rooms_due') }}</strong></div>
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
                                <td class="actions-cell">@if ($canInspect)<form method="POST" action="{{ route('hams.inspections.open', $room->id) }}" data-busy="{{ trans('hams.form_wait') }}">@csrf<button class="button small"><i class="fas fa-clipboard-check" aria-hidden="true"></i>{{ trans('hams/dashboard.inspect') }}<span class="sr-only"> {{ $room->hams_room_number }}</span></button></form>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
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
            @if ($showRepairs)
            <div class="panel" id="defects">
                <header class="panel-head">
                    <h2>{{ trans('hams/dashboard.defects_title') }}</h2>
                    @if ($dashboard['defectCount'])<a class="button small" href="{{ route($assetList, ['condition' => 'open_defects']) }}">{{ trans('hams/dashboard.view_all') }}</a>@endif
                </header>
                @if ($dashboard['defectAssets']->isEmpty())
                    <div class="empty"><strong>{{ trans('hams/dashboard.no_defects_title') }}</strong><p>{{ trans('hams/dashboard.no_defects_hint') }}</p></div>
                @else
                    <ul class="dash-feed">
                        @foreach ($dashboard['defectAssets'] as $asset)
                            <li>
                                <span class="dash-icon red"><i class="fas fa-flag" aria-hidden="true"></i></span>
                                <div>
                                    <p><a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->name ?: $asset->model }}</a> · {{ trans('hams/inspections.results.'.$asset->condition) }}</p>
                                    <small>{{ $place($asset) }} · {{ \Illuminate\Support\Carbon::parse($asset->found_at)->diffForHumans() }}</small>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @endif
            @if ($showActivity)
            <div class="panel">
                <header class="panel-head">
                    <h2>{{ trans('hams/dashboard.activity_title') }}</h2>
                    <a class="button small" href="{{ route('hams.history.index') }}">{{ trans('hams/dashboard.history') }}</a>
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
            @endif
        </div>
    </section>
</div>
