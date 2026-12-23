@extends('hams.assets.layout')
@section('title', $asset->asset_tag)
@section('crumbs')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    @once
        @push('head')
            <link rel="stylesheet" href="{{ asset('hams/inspections.css') }}">
        @endpush
    @endonce

    <section class="panel">
        <header class="panel-head">
            <h2>{{ trans('hams/assets.condition_summary') }}</h2>
            <span class="inventory-condition" data-working="{{ $asset->retired ? 'false' : 'true' }}">{{ $asset->status }}</span>
        </header>
        <dl class="facts asset-facts">
            <div><dt>{{ trans('hams/assets.asset') }}</dt><dd>{{ $asset->name ?: $asset->model }}</dd></div>
            <div><dt>{{ trans('hams/assets.age') }}</dt><dd>{{ $summary->registered ? trans('hams/assets.age_since', ['age' => ($summary->registered->diffInDays(now()) < 1 ? trans('hams/assets.under_a_day') : $summary->registered->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'minimumUnit' => 'day'])), 'date' => $summary->registered->format('M j, Y')]) : '—' }}</dd></div>
            <div><dt>{{ trans('hams/assets.inspections_count') }}</dt><dd>{{ $summary->inspections }}</dd></div>
            <div><dt>{{ trans('hams/assets.failures_last_year') }}</dt><dd>{{ trans('hams/assets.failures', ['defective' => $summary->defective, 'missing' => $summary->missing]) }}</dd></div>
            <div><dt>{{ trans('hams/assets.latest_condition') }}</dt><dd>
                @if ($summary->latest)
                    {{ trans('hams/inspections.results.'.$summary->latest->result) }} &middot; {{ now()->parse($summary->latest->submitted_at)->format('M j, Y') }}
                    @if ($summary->latest->result !== 'working')<span class="defect-flag">{{ trans('hams/inspections.needs_defect_report') }}</span>@endif
                @else
                    {{ trans('hams/assets.not_inspected') }}
                @endif
            </dd></div>
        </dl>
    </section>

    <section class="panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.condition_timeline') }}</h2></header>
        @forelse ($timeline as $entry)
            @php($at = now()->parse($entry->happened_at))
            <article class="event" data-kind="{{ $entry->kind }}">
                @if ($entry->kind === 'inspection')
                    <strong>{{ trans('hams/inspections.results.'.$entry->result) }}
                        @if ($entry->result !== 'working')<span class="defect-flag">{{ trans('hams/inspections.needs_defect_report') }}</span>@endif
                    </strong>
                    <small>{{ trans('hams/assets.inspected_in', ['room' => trim($entry->floor_name.' · '.$entry->room_number, ' ·')]) }} &middot; {{ $entry->who }} &middot; {{ $at->format('M j, Y g:i A') }}</small>
                    @if ($entry->note)<p>{{ $entry->note }}</p>@endif
                    @if (auth()->user()->hamsCan('inspect_rooms'))<p><a href="{{ route('hams.inspections.show', $entry->inspection_id) }}">{{ trans('hams/assets.view_inspection') }}</a></p>@endif
                @else
                    <strong>{{ $entry->summary && $entry->action === 'moved' ? $entry->summary : trans('hams/assets.actions.'.$entry->action) }}</strong>
                    <small>{{ $entry->who }} &middot; {{ $at->format('M j, Y g:i A') }}</small>
                    @if ($entry->action === 'reinstated' && ($room = json_decode($entry->changes ?? 'null', true)['Room']['new'] ?? null))<p>{{ trans('hams/assets.location') }}: {{ $room }}</p>@endif
                    @if ($entry->reason)<p>{{ trans('hams/assets.reason') }}: {{ $entry->reason }}</p>@endif
                @endif
            </article>
        @empty
            <p class="pad">{{ trans('hams/assets.no_condition') }}</p>
        @endforelse
        @include('hams.properties.pager', ['items' => $timeline])
    </section>
@stop
