@extends('hams.assets.layout')
@php($floorName = fn ($name) => ctype_digit((string) $name) ? trans('hams/assets.floor_label', ['floor' => $name]) : $name)
@section('title', trans('hams/reports.'.($forms ? 'blank_forms' : 'room_list')))
@section('subtitle', $property->name.' · '.($floor ? $floorName($floor->name) : trans('hams/reports.whole_property')))
@section('crumbs')<a href="{{ route('hams.inspections.index') }}">{{ trans('hams/inspections.title') }}</a> <b aria-hidden="true">/</b> @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/reports.css') }}?v={{ filemtime(public_path('hams/reports.css')) }}">@endpush
@section('actions')<button type="button" class="button primary" data-print><i class="fas fa-print" aria-hidden="true"></i>{{ trans('hams/labels.print') }}</button>@endsection
@section('page')
    <form method="get" class="panel sheet-choices">
        <label>{{ trans('hams/reports.what') }}<select name="print"><option value="rooms">{{ trans('hams/reports.room_list') }}</option><option value="forms" @selected($forms)>{{ trans('hams/reports.blank_forms') }}</option></select></label>
        <label>{{ trans('hams/assets.floor') }}<select name="floor">@unless ($forms)<option value="">{{ trans('hams/reports.whole_property') }}</option>@endunless @foreach ($floors as $choice)<option value="{{ $choice->id }}" @selected($floor?->id === $choice->id)>{{ $floorName($choice->name) }}</option>@endforeach</select></label>
        <button class="button">{{ trans('hams/reports.show') }}</button>
        <p>{{ trans('hams/reports.sheets_hint') }}</p>
    </form>
    @if ($rooms->isEmpty())
        <section class="panel"><p class="pad">{{ trans('hams/reports.none') }}</p></section>
    @elseif (! $forms)
        <section class="panel">
            <table class="report-table sheet-rooms">
                <thead><tr><th scope="col">{{ trans('hams/assets.room') }}</th><th scope="col">{{ trans('hams/assets.floor') }}</th><th scope="col">{{ trans('hams/reports.count') }}</th><th scope="col">{{ trans('hams/repairs.wrong') }}</th><th scope="col">{{ trans('hams/reports.last_inspected') }}</th></tr></thead>
                <tbody>
                    @foreach ($rooms as $room)
                        <tr><th scope="row">{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ', '.$room->name : '' }}</th><td>{{ $floorName($room->floor_name) }}</td><td>{{ $room->asset_count }}</td>
                            <td>{{ collect($room->problems)->map(fn ($count, $condition) => trans('hams/inspections.room_'.$condition, ['count' => $count]))->sortKeys()->implode(', ') ?: '—' }}</td>
                            <td>{{ $room->hams_out_of_service ? trans('hams/inspections.out_of_service') : ($room->last_inspected_at ? \App\Helpers\HamsTime::date($room->last_inspected_at).($room->due ? ', '.trans('hams/rooms.due') : '') : trans('hams/inspections.never_inspected')) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @else
        @foreach ($rooms as $room)
            <section class="panel sheet-form">
                <header class="panel-head"><h2>{{ trans('hams/dashboard.room') }} {{ $room->hams_room_number }}</h2><small>{{ $property->name }}, {{ $floorName($room->floor_name) }}</small></header>
                <table class="report-table">
                    <thead><tr><th scope="col">{{ trans('hams/assets.asset') }}</th>@foreach (['working', 'defective', 'missing'] as $result)<th scope="col">{{ trans('hams/inspections.results.'.$result) }}</th>@endforeach<th scope="col">{{ trans('hams/reports.note') }}</th></tr></thead>
                    <tbody>
                        @foreach ($assets[$room->id] ?? [] as $asset)
                            <tr><th scope="row">{{ $asset->name ?: $asset->type }}<small>{{ $asset->asset_tag }}</small></th><td><i class="sheet-box"></i></td><td><i class="sheet-box"></i></td><td><i class="sheet-box"></i></td><td class="sheet-note"></td></tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="sheet-sign"><p>{{ trans('hams/reports.inspected_by') }}<small>{{ trans('hams/reports.name_date') }}</small></p><p>{{ trans('hams/reports.checked_by') }}<small>{{ trans('hams/reports.name_date') }}</small></p></div>
            </section>
        @endforeach
    @endif
@stop
