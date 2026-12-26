@extends('hams.assets.layout')
@section('title', trans('hams/labels.title'))
@section('subtitle', trans('hams/labels.intro'))
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}">@endpush
@section('crumbs')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endsection
@section('page')
    @include('hams.partials.setup-steps', ['step' => null])
    @if ($registered)<p class="feedback" role="status">{{ trans_choice('hams/labels.registered', $registered, ['count' => number_format($registered)]) }}</p>@endif
    @if ($chosenCount)
        <section class="panel label-chosen">
            <p>{{ trans_choice('hams/labels.chosen', $chosenCount, ['count' => $chosenCount]) }}</p>
            <a class="button primary" href="{{ route('hams.assets.labels.print', ['rooms' => $chosen, 'new' => 1]) }}" target="_blank" rel="noopener"><i class="fas fa-print" aria-hidden="true"></i>{{ trans('hams/labels.print_new', ['count' => $chosenCount]) }}</a>
        </section>
    @endif
    <section class="panel">
        @if ($floors->isEmpty())
            <div class="empty"><strong>{{ trans('hams/labels.none') }}</strong><p>{{ trans('hams/labels.none_hint') }}</p></div>
        @else
            <ul class="type-rows label-floors">
                @foreach ($floors as $floor)
                    @php($new = $floor->labels - $floor->printed)
                    <li>
                        <div class="type-name"><h2>{{ ctype_digit((string) $floor->name) ? trans('hams/assets.floor_label', ['floor' => $floor->name]) : $floor->name }}</h2><p>{{ trans_choice('hams/room-classes.room_count', $floor->rooms, ['count' => $floor->rooms]) }}</p></div>
                        <p class="type-count"><strong>{{ trans_choice('hams/labels.labels', $floor->labels, ['count' => number_format($floor->labels)]) }}</strong></p>
                        <p class="type-count">{{ ! $floor->printed_at ? trans('hams/labels.not_printed') : \App\Http\Controllers\HamsAssetLabelController::printedOn($floor->printed_at) }}@if ($floor->printed_at && $new)<br>{{ trans('hams/labels.some_new', ['count' => $new]) }}@endif</p>
                        <div class="row-actions">
                            @if ($floor->printed_at && $new)<a class="button small" href="{{ route('hams.assets.labels.print', ['floor' => $floor->id, 'new' => 1]) }}" target="_blank" rel="noopener">{{ trans('hams/labels.print_new', ['count' => $new]) }}</a>@endif
                            <a class="button small" href="{{ route('hams.assets.labels.print', ['floor' => $floor->id]) }}" target="_blank" rel="noopener"><i class="fas fa-print" aria-hidden="true"></i>{{ trans($floor->printed_at && $new ? 'hams/labels.print_all' : 'hams/labels.print') }}<span class="sr-only"> {{ $floor->name }}</span></a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@stop
