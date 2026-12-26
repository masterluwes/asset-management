@extends('hams.assets.layout')
@section('title', trans('hams/labels.title'))
@section('subtitle', trans('hams/labels.intro'))
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}">@endpush
@section('crumbs')<a href="{{ session('hams.asset_list', route('hams.assets.index')) }}">{{ trans('hams/assets.title') }}</a> / @endsection
@section('page')
    @include('hams.partials.setup-steps', ['step' => null])
    @if ($registered)<p class="feedback" role="status">{{ trans_choice('hams/labels.registered', $registered, ['count' => number_format($registered)]) }}</p>@endif
    @if ($chosenCount)
        <section class="panel label-chosen">
            <p>{{ trans_choice('hams/labels.chosen', $chosenCount, ['count' => $chosenCount]) }}</p>
            <a class="button primary" href="{{ route('hams.assets.labels.print', ['rooms' => $chosen, 'new' => 1]) }}" target="_blank" rel="noopener"><i class="fas fa-print" aria-hidden="true"></i>{{ trans('hams/labels.print_new', ['count' => $chosenCount]) }}</a>
        </section>
    @endif
    @php($sizeName = fn (string $size) => str_replace('x', ' × ', $size).' mm')
    <section class="panel label-chosen label-printer">
        <p>{{ $size === 'a4' ? trans('hams/labels.on_sheets') : trans('hams/labels.on_roll', ['size' => $sizeName($size)]) }}<small>{{ trans('hams/labels.scan_hint') }}</small></p>
        <div class="row-actions">
            <a class="button small" href="{{ route('hams.assets.labels.print', ['test' => 1]) }}" target="_blank" rel="noopener">{{ trans('hams/labels.test') }}</a>
            <button type="button" class="button small" data-opens="label-size">{{ trans('hams/labels.change') }}</button>
        </div>
    </section>
    @php($custom = $size !== 'a4' && ! in_array($size, $rollSizes, true))
    @php($chosenSize = old('size', $custom ? 'other' : $size))
    <x-hams-dialog id="label-size" :title="trans('hams/labels.change_title')" :open="$errors->hasAny(['size', 'width', 'height'])">
        <form method="post" action="{{ route('hams.assets.labels.size') }}" class="property-fields">
            @csrf @method('patch')
            <label>{{ trans('hams/labels.size') }}<select name="size" required>
                <option value="a4" @selected($chosenSize === 'a4')>{{ trans('hams/labels.a4') }}</option>
                <optgroup label="{{ trans('hams/labels.label_printer') }}">
                    @foreach ($rollSizes as $roll)<option value="{{ $roll }}" @selected($chosenSize === $roll)>{{ $sizeName($roll) }}</option>@endforeach
                    <option value="other" @selected($chosenSize === 'other')>{{ trans('hams/labels.other_size') }}</option>
                </optgroup>
            </select><small>{{ trans('hams/labels.size_hint') }}</small></label>
            <div class="label-custom" data-custom @if ($chosenSize !== 'other') hidden @endif>
                @foreach (['width' => [30, 110], 'height' => [15, 110]] as $side => [$least, $most])
                    <label>{{ trans('hams/labels.'.$side) }}<input type="number" name="{{ $side }}" min="{{ $least }}" max="{{ $most }}" value="{{ old($side, $custom ? explode('x', $size)[$side === 'width' ? 0 : 1] : '') }}" inputmode="numeric">@error($side)<span class="field-error">{{ $message }}</span>@enderror</label>
                @endforeach
            </div>
            <ol class="printer-steps">@foreach (['step_driver', 'step_size', 'step_test'] as $step)<li>{{ trans('hams/labels.'.$step) }}</li>@endforeach</ol>
            <x-hams-dialog-buttons :label="trans('hams/labels.save')" />
        </form>
    </x-hams-dialog>
    <script>
        document.querySelector("#label-size select").addEventListener("change", (event) => { document.querySelector("[data-custom]").hidden = event.target.value !== "other"; });
    </script>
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
