@extends('hams.assets.layout')
@include('hams.assets.heading')
@section('crumbs')@if (auth()->user()->hamsRole() === 'property')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endif @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.history') }}</h2><a class="button small" href="{{ route('hams.history.index', ['asset' => $asset->id]) }}">{{ trans('hams.history.full_history') }}</a></header>
        {{-- Dates in a change, such as the purchase date, read like every other date. --}}
        @php($shown = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? \App\Helpers\HamsTime::day($value) : $value)
        @forelse ($history as $event)
            <article class="event">
                <strong>{{ $event->summary && $event->action === 'moved' ? $event->summary : trans('hams/assets.actions.'.$event->action) }}</strong>
                <small>{{ $event->actor_name }} &middot; {{ $event->role }} &middot; {{ \App\Helpers\HamsTime::dateTime($event->created_at) }}</small>
                @foreach (collect(json_decode($event->changes ?? 'null', true))->except('meta') as $field => $change)
                    <p>{{ $field }}: {{ $shown($change['old'] ?? '—') }} &rarr; {{ $shown($change['new'] ?? '—') }}</p>
                @endforeach
                @if ($event->reason)<p>{{ trans('hams/assets.reason') }}: {{ $event->reason }}</p>@endif
            </article>
        @empty
            <p class="pad">{{ trans('hams/assets.no_history') }}</p>
        @endforelse
    </section>
@stop
