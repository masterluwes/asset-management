@extends('hams.inspections.layout')
@section('inspection')
    @php($at = $inspection->submitted_at)
    <div class="page-head">
        <h1>{{ trans('hams/inspections.inspection_title', ['room' => $room->hams_room_number]) }}</h1>
        <span>{{ $property->name }} &middot; {{ ctype_digit((string) $room->floor) ? trans('hams/assets.floor_label', ['floor' => $room->floor]) : $room->floor }}</span>
    </div>
    <a class="button" href="{{ route('hams.inspections.history', $inspection->room_id) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/inspections.back_to_history') }}</a>
    <button type="button" class="button" data-print><i class="fas fa-print" aria-hidden="true"></i>{{ trans('hams/labels.print') }}</button>
    <p class="location-intro">{{ trans('hams/inspections.inspected_by', ['name' => $inspection->inspector_name, 'date' => \App\Helpers\HamsTime::date($at), 'time' => \App\Helpers\HamsTime::time($at)]) }}</p>
    @if ($correctedBy)<p class="feedback warning">{{ trans('hams/inspections.corrected', ['name' => $correctedBy->inspector_name, 'date' => \App\Helpers\HamsTime::dateTime($correctedBy->submitted_at)]) }} <a href="{{ route('hams.inspections.show', $correctedBy->id) }}">{{ trans('hams/inspections.see_correction') }}</a></p>@endif
    @if ($inspection->corrects_id)<p class="location-intro">{{ trans('hams/inspections.is_correction') }}. <a href="{{ route('hams.inspections.show', $inspection->corrects_id) }}">{{ trans('hams/inspections.see_first') }}</a></p>@endif
    @if ($canCorrect)<form method="POST" action="{{ route('hams.inspections.correct', $inspection->id) }}" class="correct-form" data-busy="{{ trans('hams.form_wait') }}">@csrf<button class="button">{{ trans('hams/inspections.correct') }}</button><small>{{ trans('hams/inspections.correct_hint') }}</small></form>@endif
    @unless ($hasPrevious)<p class="location-intro">{{ trans('hams/inspections.first_inspection') }}</p>@endunless

    <section class="panel">
        <ul class="checklist">
            @foreach ($results as $result)
                <li class="checklist-item recorded-result @if ($result->changed) changed @endif">
                    <strong>{{ $result->asset_tag }}</strong>
                    <span>{{ $result->model_name }}</span>
                    <span class="result-badge result-{{ $result->result }}">{{ trans('hams/inspections.results.'.$result->result) }}</span>
                    @if ($result->changed)<span class="changed-badge">{{ trans('hams/inspections.changed') }}</span>@endif
                    @if ($hasPrevious)
                        <small>{{ $result->previous ? trans('hams/inspections.previous', ['result' => trans('hams/inspections.results.'.$result->previous)]) : trans('hams/inspections.previous_none') }}</small>
                    @endif
                    @if ($result->note)<small class="recorded-note">{{ $result->note }}</small>@endif
                    @if ($result->photo)<a class="problem-photo" href="{{ $photo = \App\Http\Controllers\HamsAssetController::photoUrl($result->photo) }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ trans('hams/repairs.photo_of_problem') }}" width="120" height="90" loading="lazy"></a>@endif
                    @if ($result->now)<small class="now-note">{{ $result->now }}</small>@endif
                </li>
            @endforeach
        </ul>
    </section>
    {{-- Only on paper. --}}
    <div class="signatures"><p>{{ trans('hams/reports.inspected_by') }}: {{ $inspection->inspector_name }}</p><p>{{ trans('hams/reports.checked_by') }}</p></div>
@stop
