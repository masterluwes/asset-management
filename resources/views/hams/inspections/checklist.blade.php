@extends('hams.inspections.layout')
@section('offline', trans('hams/inspections.offline'))
@php
    $total = $areas->sum->count();
    $answers = array_filter((array) old('results'), 'is_string');
    $floorName = ctype_digit((string) $room->floor) ? trans('hams/assets.floor_label', ['floor' => $room->floor]) : $room->floor;
@endphp
@section('inspection')
    <a class="back-link" href="{{ route('hams.inspections.index', ['floor' => $room->floor_id]) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/inspections.back_to_rooms') }}</a>
    <div class="checklist-head">
        <h1>{{ trans('hams/inspections.checklist', ['room' => $room->hams_room_number]) }}</h1>
        <p>{{ $room->class ? $room->class.', ' : '' }}{{ $floorName }}</p>
    </div>

    @if ($correcting)<p class="feedback warning" role="status">{{ trans('hams/inspections.correcting', ['date' => \App\Helpers\HamsTime::dateTime($correcting->submitted_at)]) }}</p>@endif
    @if ($inspectedToday)
        <p class="feedback warning" role="alert">{{ trans('hams/inspections.inspected_today', ['time' => \App\Helpers\HamsTime::time($inspectedToday->submitted_at), 'name' => $inspectedToday->inspector_name]) }}
            <a href="{{ route('hams.inspections.show', $inspectedToday->id) }}">{{ trans('hams/inspections.see_inspection') }}</a></p>
    @endif
    @foreach ($recentlyOpened as $opened)
        <p class="feedback warning" role="alert">{{ trans('hams/inspections.opened_recently', ['name' => $opened->opened_by_name, 'time' => \App\Helpers\HamsTime::time($opened->opened_at)]) }}</p>
    @endforeach

    @if ($changed = session('roomChanged'))
        <div class="feedback warning" role="alert">
            <p>{{ trans('hams/inspections.room_changed') }}</p>
            @if ($changed['added'])<p>{{ trans('hams/inspections.room_changed_added', ['tags' => implode(', ', $changed['added'])]) }}</p>@endif
            @if ($changed['removed'])<p>{{ trans('hams/inspections.room_changed_removed', ['tags' => implode(', ', $changed['removed'])]) }}</p>@endif
        </div>
    @endif

    @if (! $total)
        <section class="panel">
            <div class="empty">
                <strong>{{ trans('hams/inspections.no_assets') }}</strong>
                <p>{{ trans('hams/inspections.no_assets_hint') }}</p>
            </div>
        </section>
        @if ($canAdd)<a class="button add-found" href="{{ route('hams.inspections.add', $checklist->id) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/inspections.not_on_list') }}</a>@endif
    @else
        <form method="POST" action="{{ route('hams.inspections.submit', $checklist->id) }}" class="inspection-form" data-check-connection data-offline="{{ trans('hams/inspections.offline') }}"
              data-draft-key="{{ $draftKey }}" data-has-input="{{ old('results') || old('notes') ? '1' : '0' }}"
              data-missing-message="{{ trans('hams/inspections.results_missing') }}">
            @csrf
            <p class="feedback error missing-message" role="alert" hidden></p>
            <p class="feedback warning" role="alert" data-scan-note hidden>{{ trans('hams/inspections.scan_not_here') }}</p>
            @foreach ($areas as $area => $assets)
                <details class="checklist-area" open data-template="{{ trans('hams/inspections.progress') }}">
                    <summary><span><strong>{{ \App\Http\Controllers\HamsAssetRecordController::areaName($area ?: null) ?? trans('hams/room-classes.area_other') }}</strong>
                        <small data-area-progress>{{ trans('hams/inspections.progress', ['checked' => $assets->whereIn('id', array_keys($answers))->count(), 'total' => $assets->count()]) }}</small></span>
                        <em aria-hidden="true">{{ trans('hams/inspections.change') }}</em></summary>
                    <ul class="panel checklist">
                        @foreach ($assets as $asset)
                            @php($last = $conditions[$asset->id] ?? null)
                            @php($inRepair = $asset->deployable !== null && ! $asset->deployable && ! $asset->pending)
                            <li class="checklist-item @error('results.'.$asset->id) missing @enderror" data-asset="{{ $asset->id }}" data-tag="{{ $asset->asset_tag }}">
                                <strong>{{ $asset->label }}</strong>
                                <span class="asset-tag">{{ $asset->asset_tag }} &middot; {{ $asset->model }}@if ($asset->hams_old_label) &middot; {{ trans('hams/inspections.old_label') }} {{ $asset->hams_old_label }}@endif</span>
                                @if ($inRepair)<span class="repair-note">{{ trans('hams/inspections.in_repair') }}</span>@endif
                                @if ($report = $reports[$asset->id] ?? null)<p class="open-report"><strong>{{ trans('hams/inspections.open_report', ['problem' => $report->problem]) }}</strong> <span>{{ trans('hams/repairs.reported_by', ['name' => $report->reported_by_name, 'date' => \App\Helpers\HamsTime::date($report->reported_at)]) }}</span></p>@endif
                                <div class="last-result">
                                    @if ($last)
                                        <span class="result-text result-{{ $last->condition }}">{{ trans('hams/inspections.last_result', ['result' => trans('hams/inspections.results.'.$last->condition)]) }}</span>
                                        <span>{{ trans('hams/inspections.last_by', ['date' => \App\Helpers\HamsTime::date($last->condition_at), 'name' => $last->condition_by]) }}</span>
                                        @if ($last->condition_note)<p>{{ trans('hams/inspections.last_note', ['note' => $last->condition_note]) }}</p>@endif
                                    @else
                                        <span>{{ trans('hams/inspections.never_inspected') }}</span>
                                    @endif
                                </div>
                                <fieldset class="result-choice">
                                    <legend class="sr-only">{{ trans('hams/inspections.result_for', ['tag' => $asset->label.' '.$asset->asset_tag]) }}</legend>
                                    @foreach (['working', 'defective', 'missing'] as $result)
                                        <label class="result result-{{ $result }}">
                                            <input type="radio" name="results[{{ $asset->id }}]" value="{{ $result }}" @checked(old('results.'.$asset->id) === $result)>
                                            <span>{{ trans('hams/inspections.results.'.$result) }}</span>
                                        </label>
                                    @endforeach
                                </fieldset>
                                <div class="result-note">
                                    <p><strong data-defective>{{ trans('hams/inspections.what_wrong') }}</strong><strong data-missing>{{ trans('hams/inspections.what_missing') }}</strong> <small>{{ trans('hams/inspections.optional') }}</small></p>
                                    <div class="reasons" hidden role="group" aria-label="{{ trans('hams/inspections.what_wrong') }}">
                                        @foreach (trans('hams/inspections.reasons')[$asset->type] ?? trans('hams/inspections.reasons')['*'] as $reason)<button type="button" aria-pressed="false" data-reason="{{ $reason }}">{{ $reason }}</button>@endforeach
                                        <button type="button" aria-pressed="false" data-reason="">{{ trans('hams/inspections.reason_other') }}</button>
                                    </div>
                                    <textarea name="notes[{{ $asset->id }}]" rows="2" maxlength="1000" aria-label="{{ trans('hams/inspections.note_for', ['name' => $asset->label]) }}">{{ is_string(old('notes.'.$asset->id)) ? old('notes.'.$asset->id) : '' }}</textarea>
                                    {{-- Sent at once by inspections.js, so it needs JavaScript. --}}
                                    <div class="result-photo" data-photo="{{ route('hams.inspections.photo', [$checklist->id, $asset->id]) }}" hidden>
                                        <a href="{{ isset($photos[$asset->id]) ? \App\Helpers\HamsPhotos::problemUrl($photos[$asset->id]) : '#' }}" target="_blank" rel="noopener" @unless (isset($photos[$asset->id])) hidden @endunless><img @isset($photos[$asset->id]) src="{{ \App\Helpers\HamsPhotos::problemUrl($photos[$asset->id]) }}" @endisset alt="{{ trans('hams/repairs.photo_of_problem') }}" width="72" height="72"></a>
                                        <label class="button"><i class="fas fa-camera" aria-hidden="true"></i><span data-photo-text data-again="{{ trans('hams/inspections.photo_again') }}" data-sending="{{ trans('hams/inspections.photo_sending') }}" data-failed="{{ trans('hams/inspections.photo_failed') }}" data-refused="{{ trans('hams/assets.photo_invalid') }}">{{ trans(isset($photos[$asset->id]) ? 'hams/inspections.photo_again' : 'hams/inspections.photo_add') }}</span>
                                            <input type="file" accept="image/*" capture="environment" class="sr-only"></label>
                                        <small role="status" data-photo-status></small>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
            @if ($canAdd)<a class="button add-found" href="{{ route('hams.inspections.add', $checklist->id) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/inspections.not_on_list') }}</a>@endif
            <div class="submit-bar">
                <p class="checklist-progress" aria-live="polite" data-template="{{ trans('hams/inspections.progress') }}. {{ trans('hams/inspections.saved_here') }}">{{ trans('hams/inspections.progress', ['checked' => count($answers), 'total' => $total]) }}</p>
                <button class="button primary">{{ trans($correcting ? 'hams/inspections.submit_correction' : 'hams/inspections.submit') }}</button>
            </div>
        </form>
    @endif
@stop
@push('head')
    <script defer src="{{ asset('hams/inspections.js') }}?v={{ filemtime(public_path('hams/inspections.js')) }}"></script>
@endpush
