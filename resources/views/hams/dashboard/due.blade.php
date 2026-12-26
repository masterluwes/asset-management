{{-- Rooms due by floor; Staff with floors assigned to them see only those. --}}
<section class="panel">
    <header class="panel-head"><h2>{{ trans($mine ? 'hams/dashboard.my_rounds' : 'hams/dashboard.rooms_due') }}</h2>@if ($canInspect && $dashboard['dueRooms']->isNotEmpty())<a href="{{ route('hams.inspections.index') }}">{{ trans('hams/dashboard.see_all', ['count' => number_format($dashboard['dueRooms']->count())]) }}</a>@endif</header>
    @if ($dashboard['roomCount'] === 0)
        <div class="empty"><strong>{{ trans('hams/dashboard.no_rooms') }}</strong>@if ($user->hamsCan('manage_rooms'))<a class="button primary" href="{{ route('hams.locations.index') }}">{{ trans('hams/dashboard.add_rooms') }}</a>@endif</div>
    @elseif ($dashboard['dueRooms']->isEmpty())
        <p class="pad">{{ trans($dashboard['nothingToInspect'] ? 'hams/inspections.no_assets_yet' : ($mine ? 'hams/dashboard.my_rounds_done' : 'hams/dashboard.no_rooms_due')) }}</p>
    @else
        <ul class="day-floors">
            @foreach ($dashboard['rooms']->whereIn('id', $dashboard['dueRooms']->pluck('id'))->groupBy('parent_id') as $floorId => $rooms)
                <li><a @if ($canInspect) href="{{ route('hams.inspections.index', ['floor' => $floorId]) }}" @endif><strong>{{ $floorName($rooms->first()->floor_name) }}</strong>
                    <span>{{ $rooms->take(8)->pluck('hams_room_number')->implode(', ') }}@if ($rooms->count() > 8) {{ trans('hams/dashboard.and_more', ['count' => $rooms->count() - 8]) }}@endif</span></a></li>
            @endforeach
        </ul>
    @endif
</section>
