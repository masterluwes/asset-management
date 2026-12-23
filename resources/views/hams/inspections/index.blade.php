@extends('hams.inspections.layout')
@push('head')
    <script defer src="{{ asset('hams/inspections.js') }}"></script>
@endpush
@section('inspection')
    @if (session('clearDraft'))<span hidden data-clear-draft="{{ session('clearDraft') }}"></span>@endif
    <div class="page-head"><h1>{{ trans('hams/inspections.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
    <p class="location-intro">{{ trans('hams/inspections.intro') }}</p>

    @if ($floors->isNotEmpty())
        <section class="panel">
            <form method="GET" action="{{ route('hams.inspections.index') }}#found-room" class="go-to-room" role="search">
                <label for="go-to-room">{{ trans('hams/inspections.go_to_room') }}</label>
                <input id="go-to-room" name="room" maxlength="20" required value="{{ $wanted }}" @if ($wanted !== '' && ! $found) aria-invalid="true" aria-describedby="go-to-room-error" @endif>
                <button class="button primary">{{ trans('hams/inspections.go') }}</button>
                @if ($wanted !== '' && ! $found)<p class="feedback error" id="go-to-room-error" role="alert">{{ trans('hams/inspections.room_not_found', ['room' => $wanted]) }}</p>@endif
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
                    <a class="tap" href="{{ route('hams.inspections.index', ['floor' => $choice->id]) }}" @if ($floor && $floor->id === $choice->id) aria-current="true" @endif>{{ $choice->name }}</a>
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
                        <li @if ($room->id === $found) id="found-room" class="found" @endif>
                            <form method="POST" action="{{ route('hams.inspections.open', $room->id) }}">
                                @csrf
                                <button class="tap room-choice">
                                    <strong>{{ $room->hams_room_number }}</strong>
                                    @if ($room->name !== $room->hams_room_number)<span class="room-name">{{ $room->name }}</span>@endif
                                    @if ($room->problems)<span class="problem-badge">{{ collect($room->problems)->map(fn ($count, $condition) => trans('hams/inspections.room_'.$condition, ['count' => $count]))->sortKeys()->implode(', ') }}</span>@endif
                                    @if ($room->due)<span class="due-badge">{{ trans('hams/inspections.due') }}</span>@endif
                                    <small>{{ $room->last_inspected_at ? trans('hams/inspections.last_inspected', ['date' => \App\Helpers\HamsTime::date($room->last_inspected_at)]) : trans('hams/inspections.never_inspected') }}</small>
                                </button>
                            </form>
                            @if ($room->last_inspected_at)<a class="history-link" href="{{ route('hams.inspections.history', $room->id) }}">{{ trans('hams/inspections.past_inspections') }}</a>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if (auth()->user()->hamsRole() === 'property')
        <section class="panel">
            <form method="POST" action="{{ route('hams.inspections.interval') }}" class="interval-form">
                @csrf @method('PATCH')
                <label>{{ trans('hams/inspections.interval') }}
                    <input type="number" name="interval" min="1" max="365" required inputmode="numeric" value="{{ is_string(old('interval')) ? old('interval') : $property->hams_inspection_interval_days }}">
                    {{ trans('hams/inspections.interval_days') }}
                </label>
                <button class="button">{{ trans('hams/inspections.interval_save') }}</button>
            </form>
        </section>
    @endif
@stop
