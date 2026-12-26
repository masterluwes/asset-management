@extends('hams.inspections.layout')
@section('inspection')
    <div class="added-done">
        <i class="fas fa-check" aria-hidden="true"></i>
        <h1>{{ trans($added->source === 'moved' ? 'hams/inspections.moved_done' : 'hams/inspections.added_done', ['type' => $added->type]) }}</h1>
        <p>{{ trans('hams/inspections.inspection_room', ['room' => $room->hams_room_number]) }}, {{ $added->asset_tag }}</p>
    </div>
    <p class="add-note">{{ $added->source === 'moved' ? trans('hams/inspections.moved_note', ['room' => $added->origin]) : trans($added->checked_at ? 'hams/inspections.added_note_admin' : 'hams/inspections.added_note') }}</p>
    <p class="add-note">{{ trans('hams/inspections.added_answers') }}</p>
    <div class="submit-bar added-actions"><a class="button primary" href="{{ route('hams.inspections.checklist', $checklist->id) }}">{{ trans('hams/inspections.back_to_checklist') }}</a><a class="button" href="{{ route('hams.inspections.add', $checklist->id) }}">{{ trans('hams/inspections.add_more') }}</a></div>
@stop
