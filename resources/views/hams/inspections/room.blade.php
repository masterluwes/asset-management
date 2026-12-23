<li @if ($room->id === $found) id="found-room" class="found" @endif>
    <form method="POST" action="{{ route('hams.inspections.open', $room->id) }}">
        @csrf
        <button class="tap room-choice">
            <strong>{{ $room->hams_room_number }}</strong>
            @if ($room->name !== $room->hams_room_number)<span class="room-name">{{ $room->name }}</span>@endif
            @if ($room->problems)<span class="problem-badge">{{ collect($room->problems)->map(fn ($count, $condition) => trans('hams/inspections.room_'.$condition, ['count' => $count]))->sortKeys()->implode(', ') }}</span>@endif
            @if ($room->due)<span class="due-badge">{{ trans('hams/inspections.due') }}</span>@endif
            @isset($room->floor)<small>{{ preg_match('/\bfloor\b/i', $room->floor) ? $room->floor : trans('hams/inspections.on_floor', ['floor' => $room->floor]) }}</small>@endisset
            <small>{{ $room->last_inspected_at ? trans('hams/inspections.last_inspected', ['date' => \App\Helpers\HamsTime::date($room->last_inspected_at)]) : trans('hams/inspections.never_inspected') }}</small>
        </button>
    </form>
    @if ($room->last_inspected_at)<a class="history-link" href="{{ route('hams.inspections.history', $room->id) }}">{{ trans('hams/inspections.past_inspections') }}</a>@endif
</li>
