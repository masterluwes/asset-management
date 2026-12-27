@extends('hams.assets.layout')
@include('hams.assets.heading')
@section('crumbs')@if (auth()->user()->hamsRole() === 'property')<a href="{{ session('hams.asset_list', route('hams.assets.index')) }}">{{ trans('hams/assets.title') }}</a> / @endif @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.history') }}</h2><a class="button small" href="{{ route('hams.history.index', ['asset' => $asset->id]) }}">{{ trans('hams/assets.search_history') }}</a></header>
        {{-- Dates in a change, such as the purchase date, read like every other date. --}}
        @php($shown = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? \App\Helpers\HamsTime::day($value) : $value)
        @forelse ($history as $event)
            <article class="event">
                <strong>@include('hams.assets.event-title')</strong>
                <small>{{ $event->who }} &middot; {{ $event->kind === 'inspection' ? trans('hams/assets.inspected_in', ['room' => trim($event->floor_name.' · '.$event->room_number, ' ·')]) : $event->role }} &middot; {{ \App\Helpers\HamsTime::dateTime($event->happened_at) }}</small>
                @if ($event->note)<p>{{ $event->note }}</p>@endif
                @foreach (collect(json_decode($event->changes ?? 'null', true))->except('meta') as $field => $change)
                    <p>{{ $field }}: {{ $shown($change['old'] ?? '—') }} &rarr; {{ $shown($change['new'] ?? '—') }}</p>
                @endforeach
                @if ($event->reason)<p>{{ trans('hams/assets.reason') }}: {{ $event->reason }}</p>@endif
            </article>
        @empty
            <p class="pad">{{ trans('hams/assets.no_history') }}</p>
        @endforelse
        @include('hams.properties.pager', ['items' => $history])
    </section>
@stop
