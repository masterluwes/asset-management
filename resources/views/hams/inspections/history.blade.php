@extends('hams.inspections.layout')
@section('inspection')
    <div class="page-head">
        <h1>{{ trans('hams/inspections.history_title', ['room' => $room->hams_room_number]) }}</h1>
        @if ($canInspect)<form method="POST" action="{{ route('hams.inspections.open', $roomId) }}" data-busy="{{ trans('hams.form_wait') }}">@csrf<button class="button primary">{{ trans('hams/inspections.inspect_room', ['room' => $room->hams_room_number]) }}</button></form>
        @else<span>{{ trans('hams/inspections.out_of_service') }}</span>@endif
    </div>
    <a class="button" href="{{ route('hams.inspections.index', ['floor' => $room->floor_id]) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/inspections.back_to_rooms') }}</a>

    <section class="panel">
        <form method="GET" action="{{ route('hams.inspections.history', $roomId) }}" class="date-filter">
            <label>{{ trans('hams/inspections.from') }} <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label>{{ trans('hams/inspections.to') }} <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            <button class="button primary">{{ trans('hams/inspections.filter') }}</button>
            <a class="button" href="{{ route('hams.inspections.history', $roomId) }}">{{ trans('hams/inspections.clear') }}</a>
        </form>
    </section>

    <section class="panel">
        @if ($inspections->isEmpty())
            <div class="empty"><strong>{{ trans('hams/inspections.no_inspections') }}</strong></div>
        @else
            <ul class="tap-list">
                @foreach ($inspections as $inspection)
                    @php($at = $inspection->submitted_at)
                    <li>
                        <a class="tap history-item" href="{{ route('hams.inspections.show', $inspection->id) }}">
                            <strong>{{ \App\Helpers\HamsTime::date($at) }} &middot; {{ \App\Helpers\HamsTime::time($at) }}</strong>
                            <span>{{ $inspection->inspector_name }}@if ($inspection->corrects_id) &middot; {{ trans('hams/inspections.is_correction') }}@endif</span>
                            <small>{{ trans('hams/inspections.counts', ['working' => (int) $inspection->working, 'defective' => (int) $inspection->defective, 'missing' => (int) $inspection->missing]) }}</small>
                        </a>
                    </li>
                @endforeach
            </ul>
            @include('hams.properties.pager', ['items' => $inspections])
        @endif
    </section>
@stop
