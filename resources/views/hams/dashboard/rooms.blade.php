{{-- Every room at a glance, by floor. The colour has words: the key above, and the name each link carries. --}}
<section class="panel all-rooms">
    <ul class="room-key" aria-hidden="true">
        @foreach (['problem', 'due', 'ok', 'closed'] as $kind)<li><i data-kind="{{ $kind }}"></i>{{ trans('hams/dashboard.room_kinds.'.$kind) }}</li>@endforeach
    </ul>
    @forelse ($dashboard['rooms']->groupBy('parent_id') as $rooms)
        <h2>{{ $floorName($rooms->first()->floor_name) }}</h2>
        <ul class="room-tiles">
            @foreach ($rooms as $room)
                @php($kind = $room->hams_out_of_service ? 'closed' : ($room->hasProblem ? 'problem' : ($room->due ? 'due' : 'ok')))
                <li><a href="{{ route('hams.locations.rooms.show', $room->id) }}" data-kind="{{ $kind }}">{{ $room->hams_room_number }}<span class="sr-only">, {{ trans('hams/dashboard.room_kinds.'.$kind) }}</span></a></li>
            @endforeach
        </ul>
    @empty
        <div class="empty"><strong>{{ trans('hams/dashboard.no_rooms') }}</strong></div>
    @endforelse
</section>
