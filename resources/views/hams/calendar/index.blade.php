{{-- One month of the property as a grid; on a phone each box shows dots instead of words. --}}
@extends('hams.shell')
@section('title', trans('hams/calendar.title'))
@push('head')
    <link rel="stylesheet" href="{{ asset('hams/inspections.css') }}">
    <link rel="stylesheet" href="{{ asset('hams/calendar.css') }}?v={{ filemtime(public_path('hams/calendar.css')) }}">
@endpush
@php
    $icons = ['due' => 'door-closed', 'done' => 'clipboard-check', 'repair' => 'wrench', 'warranty' => 'shield-alt', 'records' => 'cube'];
    $link = fn (array $query) => route('hams.calendar', array_filter($query + ['show' => $show]));
    $firstBox = $month->startOfWeek(\Carbon\CarbonInterface::SUNDAY);
    $lastBox = $month->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SATURDAY);
    $chosen = $day ? ($days[$day->toDateString()] ?? collect()) : collect();
@endphp
@section('shell')
    <main id="main" class="property-main">
        <div class="page-head"><h1>{{ trans('hams/calendar.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
        <p class="location-intro">{{ trans('hams/calendar.intro', ['property' => $property->name]) }}</p>

        <section class="panel calendar">
            <header class="panel-head">
                <h2 class="sr-only">{{ $month->format('F Y') }}</h2>
                <nav class="calendar-months" aria-label="{{ trans('hams/calendar.title') }}">
                    <a class="button" href="{{ $link(['month' => $month->subMonth()->format('Y-m')]) }}" aria-label="{{ trans('hams/calendar.previous') }}"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
                    <form method="GET" action="{{ route('hams.calendar') }}" data-month-picker>
                        @if ($show)<input type="hidden" name="show" value="{{ $show }}">@endif
                        <select name="month" aria-label="{{ trans('hams/calendar.month') }}">
                            @for ($choice = $month->startOfYear(); $choice->isSameYear($month); $choice = $choice->addMonth())
                                <option value="{{ $choice->format('m') }}" @selected($choice->isSameMonth($month))>{{ $choice->format('F') }}</option>
                            @endfor
                        </select>
                        <select name="year" aria-label="{{ trans('hams/calendar.year') }}">
                            @foreach ($years as $year)<option @selected($year === $month->year)>{{ $year }}</option>@endforeach
                        </select>
                        <noscript><button class="button">{{ trans('hams/calendar.go') }}</button></noscript>
                    </form>
                    <a class="button" href="{{ $link(['month' => $month->addMonth()->format('Y-m')]) }}" aria-label="{{ trans('hams/calendar.next') }}"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                    <a class="button calendar-today @if ($day?->isSameDay($today)) is-shown @endif" href="{{ $link([]) }}">{{ trans('hams/calendar.today') }}</a>
                </nav>
            </header>
            <nav class="calendar-kinds" aria-label="{{ trans('hams/calendar.show') }}">
                <a href="{{ route('hams.calendar', ['month' => $month->format('Y-m')]) }}" @unless ($show) aria-current="true" @endunless>{{ trans('hams/calendar.everything') }}</a>
                @foreach ($kinds as $kind)
                    <a class="kind-{{ $kind }}" href="{{ route('hams.calendar', ['month' => $month->format('Y-m'), 'show' => $kind]) }}" @if ($show === $kind) aria-current="true" @endif><i class="fas fa-{{ $icons[$kind] }}" aria-hidden="true"></i>{{ trans('hams/calendar.kinds.'.$kind) }}</a>
                @endforeach
            </nav>
            @if ($days->isEmpty())<p class="calendar-empty">{{ trans('hams/calendar.empty_month') }}</p>@endif
            <table class="calendar-grid">
                <thead><tr>
                    @for ($box = $firstBox; $box < $firstBox->addWeek(); $box = $box->addDay())
                        <th scope="col"><abbr title="{{ $box->format('l') }}">{{ $box->format('D') }}</abbr></th>
                    @endfor
                </tr></thead>
                <tbody>
                    @for ($week = $firstBox; $week <= $lastBox; $week = $week->addWeek())
                        <tr>
                            @for ($box = $week; $box < $week->addWeek(); $box = $box->addDay())
                                @php($entries = $box->isSameMonth($month) ? ($days[$box->toDateString()] ?? collect()) : collect())
                                <td @class(['other-month' => ! $box->isSameMonth($month), 'has-entries' => $entries->isNotEmpty(), 'chosen' => $day && $box->isSameDay($day)]) @if ($box->isSameDay($today)) aria-current="date" @endif>
                                    <span class="calendar-date">{{ $box->day }}</span>
                                    @foreach ($entries as $kind => $items)
                                        <a class="calendar-entry kind-{{ $kind }}" href="{{ $link(['day' => $box->toDateString()]) }}#day" aria-label="{{ trans('hams/calendar.open_day', ['kind' => trans('hams/calendar.kinds.'.$kind), 'date' => $box->format('F j'), 'count' => $items->sum('total')]) }}"><i class="fas fa-{{ $icons[$kind] }}" aria-hidden="true"></i><b>{{ $items->sum('total') }}</b> {{ trans_choice('hams/calendar.short.'.$kind, $items->sum('total')) }}</a>
                                    @endforeach
                                </td>
                            @endfor
                        </tr>
                    @endfor
                </tbody>
            </table>
        </section>

        <section class="panel calendar-day" id="day">
            <header class="panel-head"><h2>{{ $day ? $day->format('l, F j') : trans('hams/calendar.choose_day') }}</h2></header>
            @if ($day && $chosen->isEmpty())
                <div class="empty"><strong>{{ trans('hams/calendar.nothing') }}</strong><p>{{ trans('hams/calendar.nothing_hint') }}</p></div>
            @endif
            @foreach ($chosen as $kind => $items)
                <div class="day-kind">
                    <h3 class="kind-{{ $kind }}"><i class="fas fa-{{ $icons[$kind] }}" aria-hidden="true"></i>{{ trans('hams/calendar.kinds.'.$kind) }} ({{ $items->sum('total') }})</h3>
                    @if ($kind === 'due')
                        @if ($day->isSameDay($today))<p>{{ trans('hams/calendar.late_hint') }}</p>@endif
                        @foreach ([$items->take(10), $items->slice(10)] as $part)
                        @continue($part->isEmpty())
                        @if (! $loop->first)<details class="day-rest"><summary class="button">{{ trans('hams/calendar.show_rest', ['count' => $part->count()]) }}</summary>@endif
                        <ul class="due-rooms">
                            @foreach ($part as $room)
                                @include('hams.inspections.due-room', ['since' => $room->last_inspected_at ? trans('hams/inspections.last_inspected', ['date' => \App\Helpers\HamsTime::date($room->last_inspected_at)]) : trans('hams/inspections.never_inspected')])
                            @endforeach
                        </ul>
                        @if (! $loop->first)</details>@endif
                        @endforeach
                    @else
                        @if ($kind === 'warranty')<p>{{ trans('hams/calendar.warranty_hint') }}</p>@endif
                        @foreach ([$items->take(10), $items->slice(10)] as $part)
                        @continue($part->isEmpty())
                        @if (! $loop->first)<details class="day-rest"><summary class="button">{{ trans('hams/calendar.show_rest', ['count' => $part->count()]) }}</summary>@endif
                        <ul class="day-list">
                            @foreach ($part as $item)
                                <li>
                                    @if ($kind === 'done')
                                        <a href="{{ route('hams.inspections.show', $item->id) }}">{{ trans('hams/dashboard.room') }} {{ $item->room }}</a>
                                        <small>{{ trans('hams/calendar.inspected_by', ['name' => $item->inspector_name, 'time' => \App\Helpers\HamsTime::time($item->submitted_at)]) }}</small>
                                    @elseif ($kind === 'records')
                                        {{ trans_choice('hams/calendar.actions.'.$item->action, $item->total, ['count' => $item->total]) }}
                                    @else
                                        <a href="{{ route('hams.assets.show', $item->asset_id) }}">{{ $item->name ?: $item->model }}</a>
                                        <small>{{ $item->asset_tag }}@if ($kind === 'repair') &middot; {{ trans('hams/calendar.sent_by', ['name' => $item->actor_name, 'time' => \App\Helpers\HamsTime::time($item->created_at)]) }}@endif</small>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if (! $loop->first)</details>@endif
                        @endforeach
                        @if ($kind === 'records')<a class="button" href="{{ route('hams.history.index', ['from' => $day->toDateString(), 'to' => $day->toDateString()]) }}">{{ trans('hams/calendar.see_history') }}</a>@endif
                    @endif
                </div>
            @endforeach
        </section>
    </main>
@stop
