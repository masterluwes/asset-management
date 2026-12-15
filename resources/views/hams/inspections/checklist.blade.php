@extends('hams.inspections.layout')
@section('inspection')
    <div class="page-head">
        <h1>{{ trans('hams/inspections.checklist', ['room' => $room->hams_room_number]) }}</h1>
        <span>{{ $property->name }} &middot; {{ $room->floor }}</span>
    </div>
    <a class="button" href="{{ route('hams.inspections.index', ['floor' => $room->floor_id]) }}">{{ trans('hams/inspections.back_to_rooms') }}</a>

    @foreach ($recentlyOpened as $opened)
        <p class="feedback warning" role="alert">{{ trans('hams/inspections.opened_recently', ['name' => $opened->opened_by_name, 'time' => now()->parse($opened->opened_at)->format('g:i A')]) }}</p>
    @endforeach

    <section class="panel">
        @if ($assets->isEmpty())
            <div class="empty">
                <strong>{{ trans('hams/inspections.no_assets') }}</strong>
                <p>{{ trans('hams/inspections.no_assets_hint') }}</p>
            </div>
        @else
            <header class="panel-head"><h2>{{ trans_choice('hams/inspections.asset_count', $assets->flatten()->count(), ['count' => $assets->flatten()->count()]) }}</h2></header>
            @foreach ($assets as $type => $group)
                <h3 class="checklist-type">{{ $type }}</h3>
                <ul class="checklist">
                    @foreach ($group as $asset)
                        <li class="checklist-item">
                            <strong>{{ $asset->asset_tag }}</strong>
                            <span>{{ $asset->model }}</span>
                            @if ($asset->hams_old_label)<small class="room-name">{{ trans('hams/inspections.old_label') }} {{ $asset->hams_old_label }}</small>@endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif
    </section>
@stop
