{{-- The alerts under the bell (TI2-45), newest first. Opening this page marks them read. --}}
@extends('hams.assets.layout')
@section('title', trans('hams/alerts.title'))
@section('subtitle', trans('hams/alerts.intro'))
@section('crumbs')@endsection
@push('head')
    <link rel="stylesheet" href="{{ asset('hams/dashboard.css') }}?v={{ filemtime(public_path('hams/dashboard.css')) }}">
@endpush
@section('page')
    <section class="panel">
        @if ($alerts->isEmpty())
            <div class="empty"><strong>{{ trans('hams/alerts.none') }}</strong><p>{{ trans('hams/alerts.none_hint') }}</p></div>
        @else
            <ul class="day-list alert-list">
                @foreach ($alerts as $alert)
                    <li>
                        <span class="alert-icon" data-kind="{{ $alert->data['kind'] }}"><i class="fas {{ $alert->data['kind'] === 'fixed' ? 'fa-check' : 'fa-wrench' }}" aria-hidden="true"></i></span>
                        <div><a href="{{ \App\Helpers\HamsAlerts::url($alert->data) }}">{{ \App\Helpers\HamsAlerts::title($alert->data) }}</a>
                            @if ($new->has($alert->id))<span class="new-mark">{{ trans('hams/alerts.new') }}</span>@endif
                            @if ($alert->data['urgent'])<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.urgent') }}</span>@endif
                            <small>{{ trans('hams/alerts.kinds.'.$alert->data['kind'], ['name' => $alert->data['by']]) }}@if ($alert->data['note']) {{ $alert->data['note'] }}@endif</small></div>
                        <span>{{ \App\Helpers\HamsTime::dateTime($alert->created_at) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@stop
