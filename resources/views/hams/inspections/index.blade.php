@extends('hams.inspections.layout')
@push('head')
    <script defer src="{{ asset('hams/inspections.js') }}?v={{ filemtime(public_path('hams/inspections.js')) }}"></script>
@endpush
@section('inspection')
    @if (session('clearDraft'))<span hidden data-clear-draft="{{ session('clearDraft') }}"></span>@endif
    <div class="page-head"><h1>{{ trans('hams/inspections.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
    <p class="location-intro">{{ trans('hams/inspections.intro') }}</p>

    @if ($floors->isNotEmpty())
        <section class="panel">
            <form method="GET" action="{{ route('hams.inspections.index') }}#found-room" class="room-search" role="search">
                <label for="go-to-room">{{ trans('hams/inspections.go_to_room') }}</label>
                <input id="go-to-room" name="room" maxlength="20" value="{{ $wanted }}" @if ($wanted !== '' && ! $found) aria-invalid="true" aria-describedby="go-to-room-error" @endif>
                <button class="button primary">{{ trans('hams/inspections.go') }}</button>
                @if ($wanted !== '' && ! $found)<p class="feedback error" id="go-to-room-error" role="alert">{{ trans('hams/inspections.room_not_found', ['room' => $wanted]) }}</p>@endif
                @if ($closedRoom)<p class="feedback warning" role="status">{{ trans('hams/inspections.room_out_of_service', ['room' => $closedRoom]) }}</p>@endif
            </form>
        </section>
    @endif

    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams/inspections.choose_floor') }}</h2></header>
        @if ($floors->isEmpty())
            <div class="empty"><strong>{{ trans('hams/inspections.no_floors') }}</strong></div>
        @else
            <nav class="tap-list floor-list" aria-label="{{ trans('hams/inspections.choose_floor') }}">
                @foreach ($floors as $choice)
                    <a class="tap" href="{{ route('hams.inspections.index', ['floor' => $choice->id]) }}" @if ($floor && $floor->id === $choice->id) aria-current="true" @endif>{{ $choice->name }}@if ($count = $dueByFloor[$choice->id] ?? 0) <span class="due-badge">{{ trans('hams/inspections.floor_due', ['count' => $count]) }}</span>@endif</a>
                @endforeach
            </nav>
        @endif
    </section>

    @if ($floor)
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams/inspections.choose_room') }} &middot; {{ $floor->name }}</h2></header>
            @if ($rooms->isEmpty())
                <div class="empty"><strong>{{ trans('hams/inspections.no_rooms') }}</strong></div>
            @else
                <ul class="tap-list room-list">
                    @foreach ($rooms as $room)
                        @include('hams.inspections.room')
                    @endforeach
                </ul>
            @endif
        </section>
    @elseif ($dueRooms)
        <section class="panel" id="rooms-due">
            <header class="panel-head"><h2>{{ trans('hams/inspections.rooms_due', ['count' => $dueRooms->count()]) }}</h2></header>
            @if ($dueRooms->isEmpty())
                <div class="empty"><strong>{{ trans($nothingToInspect ? 'hams/inspections.no_assets_yet' : 'hams/inspections.no_rooms_due') }}</strong></div>
            @else
                <ul class="tap-list room-list">
                    @foreach ($dueRooms as $room)
                        @include('hams.inspections.room')
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if (auth()->user()->hamsRole() === 'property')
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams/inspections.schedule') }}</h2></header>
            <form method="POST" action="{{ route('hams.inspections.interval') }}" class="interval-form">
                @csrf @method('PATCH')
                <label>{{ trans('hams/inspections.interval') }}
                    <input type="number" name="interval" min="1" max="365" required inputmode="numeric" aria-describedby="interval-hint" value="{{ is_string(old('interval')) ? old('interval') : $property->hams_inspection_interval_days }}">
                    {{ trans('hams/inspections.interval_days') }}
                </label>
                <button class="button">{{ trans('hams/inspections.interval_save') }}</button>
                <small id="interval-hint">{{ trans('hams/inspections.interval_hint') }}</small>
            </form>
        </section>
    @endif
@stop
