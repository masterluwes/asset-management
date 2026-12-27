@extends('hams.inspections.layout')
@section('offline', trans('hams/inspections.offline'))
@section('inspection')
    <div class="page-head">
        <h1>{{ trans('hams/inspections.checklist', ['room' => $room->hams_room_number]) }}</h1>
        <span>{{ $property->name }} &middot; {{ $room->floor }}</span>
    </div>
    <a class="button" href="{{ route('hams.inspections.index', ['floor' => $room->floor_id]) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/inspections.back_to_rooms') }}</a>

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

    <section class="panel">
        @if ($assets->isEmpty())
            <div class="empty">
                <strong>{{ trans('hams/inspections.no_assets') }}</strong>
                <p>{{ trans('hams/inspections.no_assets_hint') }}</p>
            </div>
        @else
            <form method="POST" action="{{ route('hams.inspections.submit', $checklist->id) }}" class="inspection-form" data-check-connection data-offline="{{ trans('hams/inspections.offline') }}"
                  data-draft-key="hams-inspection-{{ $checklist->room_id }}" data-has-input="{{ old('results') || old('notes') ? '1' : '0' }}"
                  data-missing-message="{{ trans('hams/inspections.results_missing') }}">
                @csrf
                @php($total = $assets->flatten()->count())
                <header class="panel-head">
                    <h2>{{ trans_choice('hams/inspections.asset_count', $total, ['count' => $total]) }}</h2>
                    <p class="checklist-progress" aria-live="polite" data-template="{{ trans('hams/inspections.progress') }}">{{ trans('hams/inspections.progress', ['checked' => count(array_filter((array) old('results'), 'is_string')), 'total' => $total]) }}</p>
                </header>
                <p class="feedback error missing-message" role="alert" hidden></p>
                @foreach ($assets as $type => $group)
                    <h3 class="checklist-type">{{ $type }}</h3>
                    <ul class="checklist">
                        @foreach ($group as $asset)
                            <li class="checklist-item @error('results.'.$asset->id) missing @enderror" data-asset="{{ $asset->id }}">
                                <strong>{{ $asset->asset_tag }}</strong>
                                <span>{{ $asset->model }}</span>
                                @if ($asset->hams_old_label)<small class="room-name">{{ trans('hams/inspections.old_label') }} {{ $asset->hams_old_label }}</small>@endif
                                @php($last = $conditions[$asset->id] ?? null)
                                <div class="last-result">
                                    @if ($last)
                                        <span class="result-badge result-{{ $last->condition }}">{{ trans('hams/inspections.last_result', ['result' => trans('hams/inspections.results.'.$last->condition)]) }}</span>
                                        <span>{{ trans('hams/inspections.last_by', ['date' => \App\Helpers\HamsTime::date($last->condition_at), 'name' => $last->condition_by]) }}</span>
                                        @if ($last->condition !== 'working')<span class="defect-flag">{{ trans('hams/inspections.needs_defect_report') }}</span>@endif
                                        @if ($last->condition_note)<p>{{ trans('hams/inspections.last_note', ['note' => $last->condition_note]) }}</p>@endif
                                    @else
                                        <span>{{ trans('hams/inspections.not_inspected_before') }}</span>
                                    @endif
                                </div>
                                <fieldset class="result-choice">
                                    <legend class="sr-only">{{ trans('hams/inspections.result_for', ['tag' => $asset->asset_tag]) }}</legend>
                                    @foreach (['working', 'defective', 'missing'] as $result)
                                        <label @class(['result', 'result-'.$result, 'last-time' => $last?->condition === $result])>
                                            <input type="radio" name="results[{{ $asset->id }}]" value="{{ $result }}" @checked(old('results.'.$asset->id) === $result)>
                                            <span>{{ trans('hams/inspections.results.'.$result) }}@if ($last?->condition === $result)<small>{{ trans('hams/inspections.last_time') }}</small>@endif</span>
                                        </label>
                                    @endforeach
                                </fieldset>
                                <label class="result-note">{{ trans('hams/inspections.note') }}
                                    <textarea name="notes[{{ $asset->id }}]" rows="1" maxlength="1000">{{ is_string(old('notes.'.$asset->id)) ? old('notes.'.$asset->id) : '' }}</textarea>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
                <div class="submit-bar"><button class="button primary">{{ trans('hams/inspections.submit') }}</button></div>
            </form>
        @endif
    </section>
@stop
@push('head')
    <script defer src="{{ asset('hams/inspections.js') }}?v={{ filemtime(public_path('hams/inspections.js')) }}"></script>
@endpush
