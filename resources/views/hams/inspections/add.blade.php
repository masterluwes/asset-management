@extends('hams.inspections.layout')
@push('head')<script defer src="{{ asset('hams/inspections.js') }}?v={{ filemtime(public_path('hams/inspections.js')) }}"></script>@endpush
@php($link = fn ($type, $area = null) => route('hams.inspections.add', array_filter(['checklist' => $checklist->id, 'type' => $type, 'area' => $area])))
@section('inspection')
    <a class="back-link" href="{{ route('hams.inspections.checklist', $checklist->id) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/inspections.back_to_checklist') }}</a>
    <div class="checklist-head"><h1>{{ trans('hams/inspections.add_title') }}</h1><p>{{ trans('hams/inspections.inspection_room', ['room' => $room->hams_room_number]) }}{{ $room->class ? ', '.$room->class : '' }}</p></div>
    <label class="find-type">{{ trans('hams/inspections.add_search') }}<input type="search" data-find-type autocomplete="off" enterkeyhint="search"></label>
    @if ($usual->isNotEmpty())
        <section data-usual>
            <h2>{{ trans('hams/inspections.add_usual') }}</h2>
            <ul class="panel add-list">
                @foreach ($usual as $row)
                    <li><span>{{ $row->type }}@if ($row->wanted > 1)<small>{{ trans('hams/assets.room_partly', ['count' => $row->assets->count(), 'total' => $row->wanted]) }}</small>@endif</span>
                        @if ($row->to_add && ! $canAdd($row->type_id))<small>{{ trans('hams/inspections.add_not_yet') }}</small>
                        @elseif ($row->to_add)<a class="button" href="{{ $link($row->type_id, $row->area) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/rooms.add') }}<span class="sr-only"> {{ $row->type }}</span></a>
                        @else<em><i class="fas fa-check" aria-hidden="true"></i>{{ trans($row->assets->isEmpty() ? 'hams/rooms.not_here' : 'hams/assets.room_done') }}</em>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
    <section>
        <h2>{{ trans($usual->isEmpty() ? 'hams/inspections.add_all' : 'hams/inspections.add_extra') }}</h2>
        <ul class="panel add-list" data-types>
            @foreach ($types as $type)
                <li data-name="{{ mb_strtolower($type->name) }}"><span>{{ isset($here[$type->id]) ? trans('hams/inspections.add_another', ['type' => mb_strtolower($type->name)]) : $type->name }}</span>
                    @if (! $canAdd($type->id))<small>{{ trans('hams/inspections.add_not_yet') }}</small>@else<a class="button" href="{{ $link($type->id) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/rooms.add') }}<span class="sr-only"> {{ $type->name }}</span></a>@endif</li>
            @endforeach
        </ul>
        <p class="pad" data-no-type role="status" hidden>{{ trans('hams/inspections.add_no_type') }}</p>
    </section>
@stop
