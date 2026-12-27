{{-- One room to inspect, on Room inspections and in the calendar: number, since when, problems, Inspect. --}}
<li @isset($draft) data-draft="{{ $draft }}" @endisset>
    <strong>{{ $room->hams_room_number }}</strong>
    <span>{{ $since }}@if ($room->name !== $room->hams_room_number)<small>{{ $room->name }}</small>@endif
        @if ($room->problems)<small class="problem-text">{{ collect($room->problems)->map(fn ($count, $condition) => trans('hams/inspections.room_'.$condition, ['count' => $count]))->sortKeys()->implode(', ') }}</small>@endif
        <small class="half-done" hidden data-text="{{ trans('hams/inspections.half_done') }}"></small></span>
    <form method="POST" action="{{ route('hams.inspections.open', $room->id) }}" data-busy="{{ trans('hams.form_wait') }}">@csrf
        <button class="button" data-continue="{{ trans('hams/inspections.continue') }}">{{ trans('hams/inspections.inspect') }}<span class="sr-only"> {{ $room->hams_room_number }}</span></button></form>
</li>
