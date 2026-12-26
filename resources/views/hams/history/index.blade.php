{{-- Who did what (FR-10): read-only history, newest first. There are no edit or delete controls on purpose. --}}
@extends('hams.shell')

@section('title', trans('hams.history.title'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
    <link rel="stylesheet" href="{{ url('hams/history.css') }}">
@endpush

@section('shell')
<main id="main" class="access" tabindex="-1">
    <header class="page-head">
        <div>
            <h1>{{ trans('hams.history.title') }}</h1>
            <p>
                @if ($role === 'system')
                    {{ trans('hams.history.intro_system') }}
                @elseif ($role === 'maintenance')
                    {{ trans('hams.history.intro_maintenance', ['property' => $property->name]) }}
                @else
                    {{ trans('hams.history.intro_property', ['property' => $property->name]) }}
                @endif
                {{ trans('hams.history.times_in', ['zone' => $zone]) }}
            </p>
        </div>
    </header>

    @include('partials.hams-notices')

    <section class="panel history-filters" aria-label="{{ trans('hams.history.filters') }}">
        <form method="GET" action="{{ route('hams.history.index') }}">
            <div class="formgrid">
                <label>{{ trans('hams.history.from') }}
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                </label>
                <label>{{ trans('hams.history.to') }}
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                </label>
                @foreach (['floor' => 'floors', 'room' => 'rooms', 'asset' => 'assets', 'person' => 'people', 'action' => 'actions'] as $filter => $list)
                    @if ($options[$list]->isNotEmpty())
                        <label>{{ $filter === 'room' ? trans('hams.history.room_label') : trans('hams.history.'.$filter) }}
                            <select name="{{ $filter }}">
                                <option value="">{{ trans('hams.history.any') }}</option>
                                @foreach ($options[$list] as $value => $label)
                                    <option value="{{ $value }}" @selected((string) ($filters[$filter] ?? '') === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                @endforeach
            </div>
            <div class="footer">
                @if ($filtering)
                    <a class="button" href="{{ route('hams.history.index') }}">{{ trans('hams.history.clear') }}</a>
                @else
                    <span></span>
                @endif
                <button type="submit" class="button primary">{{ trans('hams.history.apply') }}</button>
            </div>
        </form>
    </section>

    <section class="panel history-results">
        @if ($rows->isEmpty())
            <div class="history-empty" role="status">
                @if ($role === 'maintenance')
                    <p>{{ trans('hams.history.maintenance_empty') }}</p>
                    <a class="button" href="{{ route('hams.assets.rooms', ['condition' => 'open_defects']) }}">{{ trans('hams.history.see_problems') }}</a>
                @else
                <p>{{ $filtering ? trans('hams.history.nothing') : trans('hams.history.none_yet') }}</p>
                @endif
                @if ($filtering && $role !== 'maintenance')
                    <a class="button" href="{{ route('hams.history.index') }}">{{ trans('hams.history.clear_filters') }}</a>
                @endif
            </div>
        @else
        <p class="history-count" role="status">
            {{ $entries->hasPages()
                ? trans('hams.history.count_page', ['first' => $entries->firstItem(), 'last' => $entries->lastItem(), 'total' => $entries->total()])
                : trans_choice('hams.history.count', $entries->total(), ['count' => $entries->total()]) }}
        </p>
        <table class="sample-table history-table">
            <thead>
                <tr>
                    <th>{{ trans('hams.history.when') }}</th>
                    <th>{{ trans('hams.history.person') }}</th>
                    <th>{{ trans('hams.history.role') }}</th>
                    <th>{{ trans('hams.history.action') }}</th>
                    <th>{{ trans('hams.history.record') }}</th>
                    <th>{{ trans('hams.history.details') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td data-label="{{ trans('hams.history.when') }}" class="history-when"><span>{{ $row['date'] }}</span> <small>{{ $row['time'] }}</small></td>
                    <td data-label="{{ trans('hams.history.person') }}">{{ $row['person'] }}</td>
                    <td data-label="{{ trans('hams.history.role') }}">{{ $row['role'] }}</td>
                    <td data-label="{{ trans('hams.history.action') }}">{{ $row['action'] }}</td>
                    <td data-label="{{ trans('hams.history.record') }}">
                        @if ($row['is_asset'])
                            @php([$tag, $name] = array_pad(explode(' · ', $row['record'], 2), 2, null))
                            <span class="asset-tag">{{ $tag }}</span>@if ($name) <small>{{ $name }}</small>@endif
                        @else
                            {{ $row['record'] }}
                        @endif
                    </td>
                    <td data-label="{{ trans('hams.history.details') }}" class="history-details-cell">
                        @if (! $row['summary'] && ! $row['reason'] && ! $row['changes'])
                            <span class="history-none">{{ trans('hams.history.nothing_to_show') }}</span>
                        @else
                        <details class="history-details">
                            <summary>{{ trans('hams.history.details') }}</summary>
                            @if ($row['summary'])
                                <p>{{ $row['summary'] }}</p>
                            @endif
                            @if ($row['reason'])
                                <p><strong>{{ trans('hams.history.reason') }}:</strong> {{ $row['reason'] }}</p>
                            @endif
                            @if ($row['changes'])
                                <table class="sample-table">
                                    <thead><tr><th>{{ trans('hams.history.field') }}</th><th>{{ trans('hams.history.old') }}</th><th>{{ trans('hams.history.new') }}</th></tr></thead>
                                    <tbody>
                                    @foreach ($row['changes'] as [$field, $old, $new])
                                        <tr>
                                            <td>{{ $field }}</td>
                                            <td data-label="{{ trans('hams.history.old') }}">{{ $old }}</td>
                                            <td data-label="{{ trans('hams.history.new') }}">{{ $new }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </details>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
        @if ($entries)
            {{ $entries->links() }}
        @endif
    </section>
</main>
@stop
