@extends('hams.assets.layout')
@php($money = fn ($amount) => trim(($snipeSettings->default_currency ?? '').' '.number_format((float) $amount, 2)))
@section('title', trans('hams/reports.value'))
@section('subtitle', trans('hams/reports.value_hint', ['count' => number_format($total), 'property' => $property->name]))
@push('head')
    <link rel="stylesheet" href="{{ asset('hams/registry.css') }}?v={{ filemtime(public_path('hams/registry.css')) }}">
    <link rel="stylesheet" href="{{ asset('hams/dashboard.css') }}?v={{ filemtime(public_path('hams/dashboard.css')) }}">
    <link rel="stylesheet" href="{{ asset('hams/reports.css') }}?v={{ filemtime(public_path('hams/reports.css')) }}">
@endpush
@section('actions')<button type="button" class="button" data-print><i class="fas fa-print" aria-hidden="true"></i>{{ trans('hams/labels.print') }}</button>@endsection
@section('page')
    <div class="property-dashboard">
        <ul class="day-tiles">
            <li><div><b class="money">{{ $money($cost) }}</b><span><strong>{{ trans('hams/reports.cost') }}</strong><small>{{ trans_choice('hams/reports.cost_missing', $noCost, ['count' => number_format($noCost)]) }}</small></span></div></li>
            <li><div><b class="money">{{ $money($value) }}</b><span><strong>{{ trans('hams/reports.worth') }}</strong><small>{{ $noValue ? trans_choice('hams/reports.worth_missing', $noValue, ['count' => number_format($noValue)]) : trans('hams/reports.worth_hint') }}</small></span></div></li>
        </ul>
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams/reports.ending') }}</h2><small>{{ trans('hams/reports.ending_hint', ['days' => $days]) }}</small></header>
            @if ($warranties->isEmpty())
                <p class="pad">{{ trans('hams/reports.no_ending', ['days' => $days]) }}</p>
            @else
                <ul class="day-list">
                    @foreach ($warranties as $asset)
                        @php($left = (int) \Illuminate\Support\Carbon::parse(\App\Helpers\HamsTime::today())->diffInDays($asset->warranty_ends))
                        <li><div><a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->name ?: $asset->model }}</a><small>{{ $asset->asset_tag }}{{ $asset->room ? ', '.trans('hams/dashboard.room').' '.$asset->room : '' }}</small></div>
                            <span>{{ \App\Helpers\HamsTime::day($asset->warranty_ends->toDateString()) }}<small>{{ trans_choice('hams/reports.days_left', $left, ['count' => $left]) }}</small></span></li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams/reports.by_type') }}</h2></header>
            @if ($types->isEmpty())
                <p class="pad">{{ trans('hams/reports.no_assets') }}</p>
            @else
                <table class="report-table value-table">
                    <thead><tr><th scope="col">{{ trans('hams/assets.type') }}</th><th scope="col">{{ trans('hams/reports.count') }}</th><th scope="col">{{ trans('hams/reports.cost') }}</th><th scope="col">{{ trans('hams/reports.worth') }}</th></tr></thead>
                    <tbody>@foreach ($types as $type)<tr><th scope="row">{{ $type->name ?: '—' }}</th><td data-label="{{ trans('hams/reports.count') }}">{{ number_format($type->count) }}</td><td data-label="{{ trans('hams/reports.cost') }}">{{ $type->cost ? $money($type->cost) : '—' }}</td><td data-label="{{ trans('hams/reports.worth') }}">{{ $type->cost ? $money($type->value) : '—' }}</td></tr>@endforeach</tbody>
                    <tfoot><tr><th scope="row">{{ trans('hams/reports.total') }}</th><td data-label="{{ trans('hams/reports.count') }}">{{ number_format($total) }}</td><td data-label="{{ trans('hams/reports.cost') }}">{{ $money($cost) }}</td><td data-label="{{ trans('hams/reports.worth') }}">{{ $money($value) }}</td></tr></tfoot>
                </table>
            @endif
        </section>
    </div>
@stop
