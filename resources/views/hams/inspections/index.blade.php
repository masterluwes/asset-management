@extends('hams.inspections.layout')
@push('head')
    <script defer src="{{ asset('hams/inspections.js') }}?v={{ filemtime(public_path('hams/inspections.js')) }}"></script>
@endpush
@php
    $isAdmin = auth()->user()->hamsRole() === 'property';
    $floorName = fn ($name) => ctype_digit((string) $name) ? trans('hams/assets.floor_label', ['floor' => $name]) : $name;
    $since = fn ($room) => $room->last_inspected_at === null ? trans('hams/inspections.never_inspected')
        : ($room->days_overdue ? trans_choice('hams/inspections.days_overdue', $room->days_overdue, ['count' => $room->days_overdue])
        : ($room->due ? trans('hams/inspections.due_today') : trans('hams/inspections.last_inspected', ['date' => \App\Helpers\HamsTime::date($room->last_inspected_at)])));
    $draftKey = fn ($room) => 'hams-inspection-user-'.auth()->id().'-room-'.$room->id;
    $open = $rooms->where('hams_out_of_service', false);
    $dueHere = $open->where('due', true); $upToDate = $open->where('due', false)->where('asset_count', '>', 0);
    $empty = $open->where('asset_count', 0); $closed = $rooms->where('hams_out_of_service', true);
    $dueTotal = $dueByFloor->sum();
@endphp
@section('inspection')
    @if (session('clearDraft'))<span hidden data-clear-draft="{{ session('clearDraft') }}"></span>@endif
    <div class="page-head inspect-head">
        <div>
            <h1>{{ trans('hams/inspections.title') }}</h1>
            <p>{{ $nothingToInspect ? trans('hams/inspections.no_assets_yet') : ($dueTotal ? trans_choice('hams/inspections.due_total', $dueTotal, ['count' => $dueTotal]).($overdue ? ', '.trans('hams/inspections.due_overdue', ['count' => $overdue]) : '') : trans('hams/inspections.no_rooms_due')) }}
                &middot; {{ trans_choice('hams/inspections.every_days', $property->hams_inspection_interval_days, ['count' => $property->hams_inspection_interval_days]) }}
                @if ($isAdmin)<button type="button" class="text-button" data-opens="inspection-schedule">{{ trans('hams/inspections.change') }}<span class="sr-only"> {{ trans('hams/inspections.schedule') }}</span></button> &middot; <a href="{{ route('hams.inspections.rounds') }}">{{ trans('hams/inspections.rounds') }}</a>@endif
                &middot; <a href="{{ route('hams.inspections.sheets') }}">{{ trans('hams/reports.sheets') }}</a></p>
        </div>
        @if ($floors->isNotEmpty())
            <form method="GET" action="{{ route('hams.inspections.index') }}" class="room-search" role="search">
                <label for="go-to-room">{{ trans('hams/inspections.go_to_room') }}</label>
                {{-- The number pad opens on a phone, unless this property has rooms like 12A. --}}
                <input id="go-to-room" name="room" maxlength="20" value="{{ $wanted }}" autocomplete="off" enterkeyhint="go" @if ($numbersOnly) inputmode="numeric" @endif @if ($wanted !== '' && ! $found) aria-invalid="true" aria-describedby="go-to-room-error" @endif>
                <button class="button">{{ trans('hams/inspections.go') }}</button>
            </form>
        @endif
    </div>
    @if ($wanted !== '' && ! $found)<p class="feedback error" id="go-to-room-error" role="alert">{{ trans('hams/inspections.room_not_found', ['room' => $wanted]) }}</p>@endif

    @if ($floors->isEmpty())
        <section class="panel"><div class="empty"><strong>{{ trans('hams/inspections.no_floors') }}</strong></div></section>
    @else
        @if ($found?->hams_out_of_service)
            <p class="feedback warning" id="found-room" role="status">{{ trans('hams/inspections.room_out_of_service', ['room' => $found->hams_room_number]) }}</p>
        @elseif ($next)
            <section class="panel next-room" @if ($found) id="found-room" @endif data-draft="{{ $draftKey($next) }}">
                <p><strong>{{ trans($found ? 'hams/inspections.found_room' : 'hams/inspections.next_room', ['room' => $next->hams_room_number]) }}</strong> {{ $since($next) }}.
                    <span class="half-done" hidden data-text="{{ trans('hams/inspections.half_done') }}"></span></p>
                @if ($found && $next->last_inspected_at)<a class="button" href="{{ route('hams.inspections.history', $next->id) }}">{{ trans('hams/inspections.past_inspections') }}</a>@endif
                <form method="POST" action="{{ route('hams.inspections.open', $next->id) }}" data-busy="{{ trans('hams.form_wait') }}">@csrf
                    <button class="button primary" data-continue="{{ trans('hams/inspections.continue_room', ['room' => $next->hams_room_number]) }}">{{ trans('hams/inspections.inspect_room', ['room' => $next->hams_room_number]) }}</button></form>
            </section>
        @endif

        <div class="inspect-columns">
            <nav class="panel inspect-floors" aria-label="{{ trans('hams/inspections.choose_floor') }}">
                <h2>{{ trans('hams/inspections.floors') }}</h2>
                <ul>
                    @foreach ($floors as $choice)
                        <li><a href="{{ route('hams.inspections.index', ['floor' => $choice->id]) }}#floor-rooms" @if ($floor?->id === $choice->id) aria-current="true" @endif>{{ $floorName($choice->name) }}<small>{{ ($count = $dueByFloor[$choice->id] ?? 0) ? trans('hams/inspections.floor_due', ['count' => $count]) : trans('hams/inspections.floor_none_due') }}</small></a></li>
                    @endforeach
                </ul>
            </nav>
            <div class="inspect-rooms" id="floor-rooms">
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/inspections.due_on', ['floor' => $floorName($floor->name)]) }}</h2><small>{{ trans_choice('hams/room-classes.room_count', $dueHere->count(), ['count' => $dueHere->count()]) }}</small></header>
                    @if ($dueHere->isEmpty())
                        <p class="pad">{{ trans($rooms->isEmpty() ? 'hams/inspections.no_rooms' : 'hams/inspections.floor_done') }}</p>
                    @else
                        <ul class="due-rooms">
                            @foreach ($dueHere as $room)
                                @include('hams.inspections.due-room', ['since' => $since($room), 'draft' => $draftKey($room)])
                            @endforeach
                        </ul>
                    @endif
                </section>
                @if ($upToDate->isNotEmpty())
                    <section class="panel">
                        <header class="panel-head"><h2>{{ trans('hams/inspections.up_to_date') }}</h2><small>{{ trans('hams/inspections.pick_room') }}</small></header>
                        <ul class="room-chips">
                            @foreach ($upToDate as $room)
                                <li><a @class(['has-problem' => $room->problems]) href="{{ route('hams.inspections.history', $room->id) }}">{{ $room->hams_room_number }}@if ($room->problems)<span class="sr-only"> {{ collect($room->problems)->map(fn ($count, $condition) => trans('hams/inspections.room_'.$condition, ['count' => $count]))->sortKeys()->implode(', ') }}</span>@endif</a></li>
                            @endforeach
                        </ul>
                        @if ($upToDate->contains(fn ($room) => (bool) $room->problems))<p class="chip-key" aria-hidden="true"><i></i>{{ trans('hams/inspections.has_problem') }}</p>@endif
                    </section>
                @endif
                @if ($empty->isNotEmpty())
                    <section class="panel quiet-rooms"><h2>{{ trans('hams/inspections.no_assets_yet') }}</h2><p>{{ trans('hams/inspections.rooms_listed', ['rooms' => $empty->pluck('hams_room_number')->implode(', ')]) }}</p></section>
                @endif
                @if ($closed->isNotEmpty())
                    <section class="panel quiet-rooms"><h2>{{ trans('hams/inspections.out_of_service') }}</h2><p>{{ trans('hams/inspections.rooms_listed', ['rooms' => $closed->pluck('hams_room_number')->implode(', ')]) }}, {{ trans('hams/inspections.no_inspection_needed') }}</p></section>
                @endif
            </div>
        </div>
    @endif

    @if ($isAdmin)
        <x-hams-dialog id="inspection-schedule" :title="trans('hams/inspections.schedule')" :open="$errors->has('interval')">
            <form method="POST" action="{{ route('hams.inspections.interval') }}" class="property-fields">
                @csrf @method('PATCH')
                <label>{{ trans('hams/inspections.interval') }}
                    <input type="number" name="interval" min="1" max="365" required inputmode="numeric" aria-describedby="interval-hint" value="{{ is_string(old('interval')) ? old('interval') : $property->hams_inspection_interval_days }}">
                    <small id="interval-hint">{{ trans('hams/inspections.interval_hint') }}</small></label>
                <input type="hidden" name="staff_add_assets" value="0">
                <label class="check-line"><input type="checkbox" name="staff_add_assets" value="1" @checked(old('staff_add_assets', $property->hams_staff_add_assets))> <span>{{ trans('hams/inspections.staff_add') }}<small>{{ trans('hams/inspections.staff_add_hint') }}</small></span></label>
                <x-hams-dialog-buttons :label="trans('hams/inspections.interval_save')" />
            </form>
        </x-hams-dialog>
    @endif
@stop
