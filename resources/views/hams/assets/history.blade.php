@extends('hams.assets.layout')
@section('title', $asset->asset_tag)
@section('crumbs')@if (auth()->user()->hamsRole() === 'property')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endif @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.history') }}</h2><a href="{{ route('hams.history.index', ['asset' => $asset->id]) }}">{{ trans('hams.history.full_history') }}</a></header>
        @forelse ($history as $event)
            <article class="event">
                <strong>{{ $event->summary && $event->action === 'moved' ? $event->summary : trans('hams/assets.actions.'.$event->action) }}</strong>
                <small>{{ $event->actor_name }} &middot; {{ $event->role }} &middot; {{ $event->created_at }}</small>
                @foreach (collect(json_decode($event->changes ?? 'null', true))->except('meta') as $field => $change)
                    <p>{{ $field }}: {{ $change['old'] ?? '—' }} &rarr; {{ $change['new'] ?? '—' }}</p>
                @endforeach
                @if ($event->reason)<p>{{ trans('hams/assets.reason') }}: {{ $event->reason }}</p>@endif
            </article>
        @empty
            <p class="pad">{{ trans('hams/assets.no_history') }}</p>
        @endforelse
    </section>
@stop
