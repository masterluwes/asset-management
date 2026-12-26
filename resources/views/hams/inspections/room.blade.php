{{-- One room as a card. Every part keeps its place, also when a room has no name, badge or past inspection, so cards line up. --}}
<li @if ($room->id === $found) id="found-room" class="found" @endif>
    <form method="POST" action="{{ route('hams.inspections.open', $room->id) }}" data-busy="{{ trans('hams.form_wait') }}">
        @csrf
        <button class="tap room-choice">
            <span class="room-title"><strong>{{ $room->hams_room_number }}</strong>@if ($room->name !== $room->hams_room_number) <span class="room-name">{{ $room->name }}</span>@endif</span>
            @isset($room->floor)<small>{{ ctype_digit((string) $room->floor) ? trans('hams/inspections.on_floor', ['floor' => $room->floor]) : $room->floor }}</small>@endisset
            <small>{{ $room->last_inspected_at ? trans('hams/inspections.last_inspected', ['date' => \App\Helpers\HamsTime::date($room->last_inspected_at)]) : trans('hams/inspections.never_inspected') }}</small>
            <span class="room-badges">
                @if ($room->due)<span class="due-badge">{{ trans('hams/inspections.due') }}</span>@endif
                @if ($room->problems)<span class="problem-badge">{{ collect($room->problems)->map(fn ($count, $condition) => trans('hams/inspections.room_'.$condition, ['count' => $count]))->sortKeys()->implode(', ') }}</span>@endif
            </span>
        </button>
    </form>
    @if ($room->last_inspected_at)
        <a class="room-past" href="{{ route('hams.inspections.history', $room->id) }}"><i class="fas fa-history" aria-hidden="true"></i>{{ trans('hams/inspections.past_inspections') }}<span class="sr-only"> {{ $room->hams_room_number }}</span></a>
    @else
        <span class="room-past">{{ trans('hams/inspections.no_past_inspections') }}</span>
    @endif
</li>
