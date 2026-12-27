@extends('hams.shell')
@section('title', trans('hams/rooms.title', ['number' => $room->hams_room_number]))
@section('crumbs')<a href="{{ route('hams.locations.index', ['floor' => $floor->id]) }}#room-{{ $room->id }}">{{ trans('hams/locations.title') }}</a> / @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}">@endpush
@php
    $sentForm = is_string(old('_form')) ? old('_form') : '';
    $refused = fn (string $form) => $sentForm === $form && $errors->any();
    // A clicked "Add" opens the register form with this room and asset already chosen.
    $addTo = fn (?object $row = null) => route('hams.assets.create', array_filter(['room' => $room->id, 'model' => $row->model_id ?? null, 'area' => $row->area ?? null]));
@endphp
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @include('hams.partials.top-error', ['beside' => ['name', 'status', 'room_class_id']])
            <div class="page-head">
                <div class="page-title">
                    <h1>{{ trans('hams/rooms.title', ['number' => $room->hams_room_number]) }}</h1>
                    <p class="page-subtitle">
                        @if ($room->name !== $room->hams_room_number)<strong>{{ $room->name }}</strong> &middot; @endif
                        {{ $type ?? trans('hams/locations.types.'.$room->hams_room_type) }} &middot; {{ ctype_digit((string) $floor->name) ? trans('hams/assets.floor_label', ['floor' => $floor->name]) : $floor->name }} &middot;
                        {{ $inspected->last_inspected_at ? trans('hams/rooms.inspected', ['date' => \App\Helpers\HamsTime::date($inspected->last_inspected_at)]) : trans('hams/rooms.never_inspected') }}
                        @if ($room->hams_out_of_service)<span class="inventory-condition" data-working="false">{{ trans('hams/locations.out_of_service') }}</span>
                        @elseif ($inspected->due)<span class="inventory-condition" data-tone="due">{{ trans('hams/rooms.due') }}</span>@endif
                    </p>
                </div>
                <div class="page-actions">
                    @if ($canManage)<button type="button" class="button" data-opens="edit-room-{{ $room->id }}"><i class="fas fa-pen" aria-hidden="true"></i>{{ trans('hams/rooms.edit') }}</button>@endif
                    @if ($canInspect)<a class="button" href="{{ route('hams.inspections.history', $room->id) }}"><i class="fas fa-history" aria-hidden="true"></i>{{ trans('hams/rooms.past') }}</a>@endif
                    @if ($canRegister)<a class="button {{ $canInspect && $inspected->due ? '' : 'primary' }}" href="{{ $addTo() }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/rooms.add_asset') }}</a>@endif
                    @if ($canInspect && ! $room->hams_out_of_service && $inspected->asset_count)
                        <form method="post" action="{{ route('hams.inspections.open', $room->id) }}">@csrf<button class="button {{ $inspected->due || ! $canRegister ? 'primary' : '' }}"><i class="fas fa-clipboard-check" aria-hidden="true"></i>{{ trans('hams/rooms.inspect') }}</button></form>
                    @endif
                </div>
            </div>

            @if ($problems->isNotEmpty())
                <section class="asset-problem" aria-labelledby="room-problems">
                    <span class="asset-problem-icon"><i class="fas fa-flag" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="room-problems">{{ trans_choice('hams/rooms.to_fix', $problems->count(), ['count' => $problems->count()]) }}</h2>
                        <ul class="room-problems">
                            @foreach ($problems as $asset)
                                <li><a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->type }}</a>: @if ($what = $asset->problem ?: $asset->condition_note){{ rtrim($what, '.') }}. @endif{{ $asset->state === 'repair' && $asset->sent_at ? trans('hams/repairs.in_repair_since', ['date' => \App\Helpers\HamsTime::date($asset->sent_at)]) : trans('hams/repairs.states.'.$asset->state) }}.
                                    @if ($asset->room_blocked)<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.room_blocked') }}</span>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            <section class="panel room-contents">
                <header class="panel-head">
                    <h2>{{ trans('hams/rooms.contents') }}</h2>
                    <p class="room-counts">{{ collect([
                        $type ? trans_choice('hams/rooms.count_added', $counts['added'], ['count' => $counts['added']]) : trans_choice('hams/rooms.count_all', $counts['added'], ['count' => $counts['added']]),
                        $counts['extra'] ? trans_choice('hams/rooms.count_extra', $counts['extra'], ['count' => $counts['extra']]) : null,
                        $counts['to_add'] ? trans_choice('hams/rooms.count_to_add', $counts['to_add'], ['count' => $counts['to_add']]) : null,
                    ])->filter()->implode(', ') }}</p>
                </header>
                @forelse ($areas as $area => $rows)
                    <h3 class="room-area">{{ $area === '' ? trans('hams/room-classes.area_other') : trans('hams/room-classes.areas.'.$area) }}</h3>
                    <ul class="room-assets">
                        @foreach ($rows as $row)
                            @foreach ($row->assets as $i => $asset)
                                <li>
                                    <div class="room-asset-name">
                                        <a href="{{ route('hams.assets.show', $asset->id) }}">{{ $row->assets->count() > 1 ? trans('hams/rooms.numbered', ['type' => $row->type, 'number' => $i + 1, 'total' => $row->assets->count()]) : $row->type }}</a>
                                        <small>{{ $asset->model }}</small>
                                    </div>
                                    <span class="asset-tag">{{ $asset->asset_tag }}</span>
                                    <div class="room-asset-state">
                                        {{-- The ones over the usual number are the extra ones. --}}
                                        @if ($i >= $row->assets->count() - $row->extra)<span class="room-extra">{{ trans('hams/rooms.extra') }}</span>@endif
                                        @if ($asset->state !== 'ok')<x-hams-asset-badge :asset="$asset" />@endif
                                        @if ($canRegister && $asset->state === 'send')
                                            <form method="post" action="{{ route('hams.assets.send') }}">@csrf<input type="hidden" name="ids[]" value="{{ $asset->id }}"><button class="button small">{{ trans('hams/repairs.send') }}<span class="sr-only"> {{ $asset->asset_tag }}</span></button></form>
                                        @elseif ($canRegister && $asset->state === 'repair')
                                            <form method="post" action="{{ route('hams.assets.back', $asset->id) }}">@csrf<button class="button small">{{ trans('hams/repairs.back') }}<span class="sr-only"> {{ $asset->asset_tag }}</span></button></form>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                            @if ($row->to_add)
                                <li class="room-to-add">
                                    <div class="room-asset-name"><strong>{{ $row->type }}</strong><small>{{ trans_choice('hams/rooms.count_to_add', $row->to_add, ['count' => $row->to_add]) }}</small></div>
                                    <div class="room-asset-state">
                                        @if ($canManage)
                                            <form method="post" action="{{ route('hams.locations.rooms.none', $room->id) }}">@csrf
                                                <input type="hidden" name="type" value="{{ $row->type_id }}"><input type="hidden" name="area" value="{{ $row->area }}">
                                                <button class="link-button">{{ trans('hams/rooms.none') }}<span class="sr-only">: {{ $row->type }}</span></button>
                                            </form>
                                        @endif
                                        @if ($canRegister)<a class="button small" href="{{ $addTo($row) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/rooms.add') }}<span class="sr-only"> {{ $row->type }}</span></a>@endif
                                    </div>
                                </li>
                            @endif
                            @if ($row->none)
                                <li class="room-none">
                                    <div class="room-asset-name"><strong>{{ $row->type }}@if ($row->none->quantity > 1) × {{ $row->none->quantity }}@endif</strong><small>{{ trans('hams/rooms.marked', ['name' => $row->none->marked_by_name, 'date' => \App\Helpers\HamsTime::date($row->none->created_at)]) }}</small></div>
                                    <div class="room-asset-state">
                                        <span>{{ trans('hams/rooms.not_here') }}</span>
                                        @if ($canManage)
                                            <form method="post" action="{{ route('hams.locations.rooms.none.undo', [$room->id, $row->none->id]) }}">@csrf @method('DELETE')<button class="link-button">{{ trans('hams/rooms.undo') }}<span class="sr-only">: {{ $row->type }}</span></button></form>
                                        @endif
                                    </div>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                @empty
                    <div class="empty"><strong>{{ trans('hams/rooms.empty') }}</strong>@if ($canManage)<p>{{ trans('hams/rooms.empty_hint') }}</p>@endif</div>
                @endforelse
            </section>
            @if ($canManage)@include('hams.locations.edit-room', ['from' => 'room'])@endif
        </main>
@stop
