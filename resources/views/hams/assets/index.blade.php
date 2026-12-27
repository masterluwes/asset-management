@extends('hams.assets.layout')
@php
    $state = $filters['state'];
    $waits = in_array($state, ['send', 'repair', 'missing'], true);
    $more = count(array_filter([$filters['room'], $filters['department'], $filters['status']]));
    // The other filters stay when a chip, a heading or a page is chosen.
    $with = fn (array $change) => route($pageRoute, array_filter(array_merge($filters, ['sort' => $sort, 'dir' => $sort && $down ? 'desc' : null], $change)));
    $floorName = fn ($name) => ctype_digit((string) $name) ? trans('hams/assets.floor_label', ['floor' => $name]) : $name;
    $columns = $waits
        ? ['room' => trans('hams/assets.room'), 'asset' => trans('hams/assets.asset'), null => trans('hams/repairs.wrong'), 'waiting' => trans('hams/repairs.'.['send' => 'waiting', 'repair' => 'since', 'missing' => 'missing_for'][$state])]
        : ['room' => trans('hams/assets.room'), 'asset' => trans('hams/assets.asset'), 'type' => trans('hams/assets.type'), null => trans('hams/departments.department')];
    $tickable = $canManage && $state !== 'retired';
@endphp
@section('title', trans($page === 'rooms' ? 'hams/assets.rooms_title' : 'hams/assets.title'))
@section('subtitle', trans_choice('hams/assets.total', $counts['all'], ['count' => number_format($counts['all']), 'property' => $property->name]))
@push('head')
    <link rel="stylesheet" href="{{ asset('hams/registry.css') }}?v={{ filemtime(public_path('hams/registry.css')) }}">
    <script defer src="{{ asset('hams/asset-list.js') }}?v={{ filemtime(public_path('hams/asset-list.js')) }}"></script>
@endpush
@if ($canManage)
    @section('actions')
        @if ($page === 'registry')<a class="button" href="{{ route('hams.assets.labels') }}"><i class="fas fa-print" aria-hidden="true"></i>{{ trans('hams/repairs.print_labels') }}</a>@endif
        <a class="button primary" href="{{ route('hams.assets.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/assets.register') }}</a>
    @endsection
@endif
@section('page')
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    @if ($canManage && ($unchecked = \App\Http\Controllers\HamsFoundAssetController::unchecked((int) request()->attributes->get('hamsCompanyIds')[0])->count()))
        <p class="feedback warning added-notice">{{ trans_choice('hams/assets.added_waiting', $unchecked, ['count' => $unchecked]) }} <a href="{{ route('hams.assets.added') }}">{{ trans('hams/assets.added_check') }}</a></p>
    @endif

    <section class="panel registry">
        <form method="get" action="{{ route($pageRoute) }}" id="asset-filters" class="registry-filters" data-registry-filters>
            @if ($state)<input type="hidden" name="state" value="{{ $state }}">@endif
            <label class="registry-search"><span class="sr-only">{{ trans('hams/assets.search') }}</span>
                <i class="fas fa-search" aria-hidden="true"></i>
                <input type="search" name="q" maxlength="100" value="{{ $filters['q'] }}" autocomplete="off" placeholder="{{ trans('hams/assets.search_placeholder') }}">
            </label>
            <label><span class="sr-only">{{ trans('hams/assets.floor') }}</span>
                <select name="floor" data-floor-picker data-send>
                    <option value="">{{ trans('hams/assets.any_floor') }}</option>
                    @foreach ($floors as $floor)<option value="{{ $floor->id }}" @selected($filters['floor'] === (int) $floor->id)>{{ $floorName($floor->name) }}</option>@endforeach
                </select>
            </label>
            <label><span class="sr-only">{{ trans('hams/assets.type') }}</span>
                <select name="type" data-send>
                    <option value="">{{ trans('hams/assets.any_type') }}</option>
                    @foreach ($types as $type)<option value="{{ $type->id }}" @selected($filters['type'] === (int) $type->id)>{{ $type->name }}</option>@endforeach
                </select>
            </label>
            <details class="registry-more" @if ($more) open @endif>
                <summary class="button"><i class="fas fa-sliders-h" aria-hidden="true"></i>{{ trans('hams/repairs.more_filters') }}@if ($more)<span class="filter-count">{{ $more }}</span>@endif</summary>
                <div>
                    <label>{{ trans('hams/assets.room') }}
                        <select name="room" data-room-picker>
                            <option value="">{{ trans('hams/assets.any_room') }}</option>
                            @foreach ($rooms as $room)<option value="{{ $room->id }}" data-floor="{{ $room->parent_id }}" @selected($filters['room'] === (int) $room->id)>{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ', '.$room->name : '' }}</option>@endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/departments.department') }}
                        <select name="department">
                            <option value="">{{ trans('hams/assets.any_department') }}</option>
                            @foreach ($departments as $department)<option value="{{ $department->id }}" @selected($filters['department'] === (int) $department->id)>{{ $department->name }}</option>@endforeach
                        </select>
                    </label>
                </div>
            </details>
            <noscript><button class="button">{{ trans('hams/assets.search_button') }}</button></noscript>
        </form>

        <nav class="registry-chips" aria-label="{{ trans('hams/assets.status') }}">
            <a href="{{ $with(['state' => null, 'sort' => null, 'dir' => null]) }}" @if (! $state) aria-current="true" @endif>{{ trans('hams/repairs.all') }} <b>{{ number_format($counts['all']) }}</b></a>
            @foreach (\App\Helpers\HamsRepairs::STATES as $choice)
                @if (($counts[$choice] ?? 0) || $state === $choice)
                    <a href="{{ $with(['state' => $choice, 'sort' => null, 'dir' => null]) }}" @if ($state === $choice) aria-current="true" @endif>{{ trans('hams/repairs.states.'.$choice) }} <b>{{ number_format($counts[$choice] ?? 0) }}</b></a>
                @endif
            @endforeach
        </nav>

        @if ($assets->isEmpty())
            <div class="empty">
                <strong>{{ trans('hams/assets.none') }}</strong>
                <p>{{ trans('hams/assets.none_hint') }}</p>
                <a class="button" href="{{ route($pageRoute) }}">{{ trans('hams/assets.clear') }}</a>
            </div>
        @else
            <table class="registry-table" data-row-links>
                <thead><tr>
                    @if ($tickable)<th class="tick"><input type="checkbox" data-tick-all form="registry-ticked" aria-label="{{ trans('hams/repairs.tick_all') }}"></th>@endif
                    @foreach ($columns as $key => $label)
                        <th scope="col" @if ($key !== '' && $sort === $key) aria-sort="{{ $down ? 'descending' : 'ascending' }}" @endif>
                            @if ($key !== '')<a href="{{ $with(['sort' => $key, 'dir' => $sort === $key && ! $down ? 'desc' : null]) }}" aria-label="{{ trans('hams/repairs.sort_by', ['column' => $label]) }}">{{ $label }}<i class="fas {{ $sort === $key ? ($down ? 'fa-sort-down' : 'fa-sort-up') : 'fa-sort' }}" aria-hidden="true"></i></a>@else{{ $label }}@endif
                        </th>
                    @endforeach
                    @if (! $waits)<th scope="col">{{ trans('hams/assets.status') }}</th>@endif
                </tr></thead>
                <tbody>
                    @foreach ($assets as $asset)
                        <tr>
                            @if ($tickable)<td class="tick"><input type="checkbox" name="ids[]" value="{{ $asset->id }}" form="registry-ticked" data-state="{{ $asset->state }}" aria-label="{{ trans('hams/repairs.tick', ['tag' => $asset->asset_tag]) }}"></td>@endif
                            <td class="registry-room">
                                @if ($asset->room)<strong>{{ $asset->room }}</strong><small>{{ $floorName($asset->floor) }}</small>@else<small>{{ trans('hams/assets.not_placed') }}</small>@endif
                            </td>
                            <td class="registry-asset">
                                <a href="{{ route('hams.assets.show', $asset->id) }}" data-row-link>{{ $asset->name ?: $asset->model }}</a>
                                <small>{{ $asset->asset_tag }}@if ($asset->serial), {{ trans('hams/assets.serial') }} {{ $asset->serial }}@endif @if ($asset->hams_old_label), {{ trans('hams/assets.old_label') }} {{ $asset->hams_old_label }}@endif</small>
                            </td>
                            @if ($waits)
                                <td class="registry-wrong">{{ ($asset->problem ?: $asset->condition_note) ?: trans('hams/repairs.no_note') }}
                                    @if (\App\Helpers\HamsRepairs::missingInRepair($asset))<span class="inventory-condition" data-tone="missing">{{ trans('hams/repairs.states.missing') }}</span>@endif
                                    @if ($asset->urgent)<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.urgent') }}</span>@endif
                                    @if ($asset->room_blocked)<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.room_blocked') }}</span>@endif
                                    @if ($state === 'repair')<small>{{ trans('hams/repairs.'.($asset->fixed_at ? 'ready' : ($asset->started_at ? 'started' : 'not_started'))) }}</small>@endif
                                </td>
                                <td @class(['registry-days', 'long' => $asset->since && \App\Helpers\HamsRepairs::dayCount($asset->since) >= 14])>{{ \App\Helpers\HamsRepairs::days($asset->since) ?? '—' }}</td>
                            @else
                                <td class="registry-type">{{ $asset->type }}</td>
                                <td class="registry-department">{{ $asset->department ?: '—' }}</td>
                                <td class="registry-status"><x-hams-asset-badge :asset="$asset" />
                                    @if (in_array($asset->state, ['send', 'missing', 'repair'], true) && ($asset->problem ?: $asset->condition_note))<small>{{ \Illuminate\Support\Str::limit($asset->problem ?: $asset->condition_note, 80) }}</small>@endif</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <nav class="registry-pages" aria-label="{{ trans('hams/labels.page', ['page' => $assets->currentPage(), 'pages' => $assets->lastPage()]) }}">
                <span role="status">{{ trans('hams/repairs.range', ['from' => number_format($assets->firstItem()), 'to' => number_format($assets->lastItem()), 'total' => number_format($assets->total())]) }}</span>
                @if ($assets->previousPageUrl())<a class="button" href="{{ $assets->previousPageUrl() }}">{{ trans('hams/labels.previous_page') }}</a>@endif
                @if ($assets->nextPageUrl())<a class="button" href="{{ $assets->nextPageUrl() }}">{{ trans('hams/labels.next_page') }}</a>@endif
            </nav>
        @endif
    </section>
    @if ($tickable)@include('hams.assets.ticked-bar')@endif
@stop
