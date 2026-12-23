{{-- Who did what (FR-10): read-only history, newest first. There are no edit or delete controls on purpose. --}}
@extends('hams.shell')

@section('title', trans('hams.history.title'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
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
        <a class="button" href="{{ route('hams.workspace') }}">{{ trans('hams.back_to_workspace') }}</a>
    </header>

    @include('partials.hams-notices')

    <section class="panel">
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
                <a href="{{ route('hams.history.index') }}">{{ trans('hams.history.clear') }}</a>
                <button type="submit" class="button primary">{{ trans('hams.history.apply') }}</button>
            </div>
        </form>
    </section>

    <section class="panel">
        <table class="sample-table">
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
            @forelse ($rows as $row)
                <tr>
                    <td data-label="{{ trans('hams.history.when') }}">{{ $row['when'] }}</td>
                    <td data-label="{{ trans('hams.history.person') }}">{{ $row['person'] }}</td>
                    <td data-label="{{ trans('hams.history.role') }}">{{ $row['role'] }}</td>
                    <td data-label="{{ trans('hams.history.action') }}">{{ $row['action'] }}</td>
                    <td data-label="{{ trans('hams.history.record') }}">{{ $row['record'] }}</td>
                    <td data-label="{{ trans('hams.history.details') }}">
                        <details class="role-change">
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
                            @elseif (! $row['summary'] && ! $row['reason'])
                                <p>{{ trans('hams.history.no_changes') }}</p>
                            @endif
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">{{ trans('hams.history.nothing') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($entries)
            {{ $entries->links() }}
        @endif
    </section>
</main>
@stop
