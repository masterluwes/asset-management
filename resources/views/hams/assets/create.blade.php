@extends('hams.assets.layout')
@push('head')<script defer src="{{ asset('hams/departments.js') }}"></script>@endpush
@section('title', trans('hams/assets.register'))
@section('crumbs')<a href="{{ route($listRoute) }}">{{ trans($listRoute === 'hams.assets.index' ? 'hams/assets.title' : 'hams/assets.rooms_title') }}</a> / @endsection
@section('page')
    {{-- Errors shown beside their field are not repeated here; forms.js already sums them up at the top. --}}
    @if ($errors->any() && ! $errors->hasAny(['model_id', 'department_id', 'room_ids', 'serial']))<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    @php
        $preview = session('preview');
        $chosen = array_map('strval', array_filter((array) old('room_ids', []), 'is_scalar'));
    @endphp
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.register_details') }}</h2></header>
        @if ($models->isEmpty())
            <div class="empty"><strong>{{ trans('hams/assets.no_models') }}</strong><p>{{ trans('hams/assets.no_models_hint') }}</p>
                <p><a href="{{ route('hams.assets.request-model') }}">{{ trans('hams/assets.request_model') }}</a></p></div>
        @else
            <form method="post" action="{{ route('hams.assets.store') }}" class="property-fields">
                @csrf
                {{-- TI2-182: public/hams/departments.js shows the next tag once a department and a model are chosen. --}}
                <div class="tag-preview" data-tag-preview data-property="{{ $property->property_code }}" data-numbers="{{ json_encode((object) $nextNumbers) }}">
                    <span>{{ trans('hams/assets.tag') }}</span>
                    <div aria-live="polite"><strong hidden></strong><small data-tag-pick>{{ trans('hams/departments.tag_pick') }}</small></div>
                    <small>{{ trans('hams/departments.tag_hint') }}</small>
                </div>
                <label>{{ trans('hams/assets.model') }}
                    <select name="model_id" required @error('model_id') aria-invalid="true" @enderror>
                        <option value="">{{ trans('hams/assets.choose_model') }}</option>
                        @foreach ($models->groupBy('type') as $type => $choices)
                            <optgroup label="{{ $type }}">
                                @foreach ($choices as $choice)
                                    <option value="{{ $choice->id }}" data-type-code="{{ $choice->type_code }}" @selected((int) old('model_id') === (int) $choice->id)>{{ $choice->name }}{{ $choice->maker ? ' · '.$choice->maker : '' }}{{ $choice->type_code ? '' : ' ('.trans('hams/departments.types.no_code').')' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('model_id')<span class="error">{{ $message }}</span>@enderror
                    <small><a href="{{ route('hams.assets.request-model') }}">{{ trans('hams/assets.request_model_link') }}</a></small>
                </label>
                @include('hams.assets.department-select', ['required' => true])
                <fieldset class="room-choices" @error('room_ids') aria-invalid="true" @enderror aria-describedby="rooms-hint">
                    <legend>{{ trans('hams/assets.rooms') }}</legend>
                    <small id="rooms-hint">{{ trans('hams/assets.rooms_hint') }}</small>
                    @error('room_ids')<span class="error">{{ $message }}</span>@enderror
                    @forelse ($floors as $floor)
                        @php $floorRooms = $rooms->where('parent_id', $floor->id); @endphp
                        @if ($floorRooms->isNotEmpty())
                            <fieldset class="room-floor">
                                <legend>{{ $floor->name }}</legend>
                                <div class="room-grid">
                                    @foreach ($floorRooms as $room)
                                        <label class="room-choice"><input type="checkbox" name="room_ids[]" value="{{ $room->id }}" @checked(in_array((string) $room->id, $chosen, true))>
                                            <span>{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ' · '.$room->name : '' }}{{ $room->hams_out_of_service ? ' ('.trans('hams/locations.out_of_service').')' : '' }}</span></label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif
                    @empty
                        <p>{{ trans('hams/assets.no_rooms') }}</p>
                    @endforelse
                </fieldset>
                <p class="status-note"><strong>{{ trans('hams/assets.status') }}:</strong> {{ trans('hams/assets.status_new') }}</p>
                <div class="formgrid">
                    <label>{{ trans('hams/assets.serial') }}
                        <input name="serial" maxlength="191" value="{{ (is_string(old('serial')) ? old('serial') : '') }}" autocomplete="off" @error('serial') aria-invalid="true" @enderror>
                        @error('serial')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <label>{{ trans('hams/assets.old_label') }}
                        <input name="old_label" maxlength="100" value="{{ (is_string(old('old_label')) ? old('old_label') : '') }}" autocomplete="off">
                        <small>{{ trans('hams/assets.old_label_hint') }}</small>
                    </label>
                </div>
                @include('hams.assets.purchase-fields')
                <label>{{ trans('hams/assets.notes_optional') }}
                    <textarea name="notes" rows="3" maxlength="2000">{{ (is_string(old('notes')) ? old('notes') : '') }}</textarea>
                </label>
                <details class="more-details" @if (is_string(old('name')) && old('name') !== '') open @endif>
                    <summary>{{ trans('hams/assets.more_details') }}</summary>
                    <label>{{ trans('hams/assets.name') }}
                        <input name="name" maxlength="255" value="{{ (is_string(old('name')) ? old('name') : '') }}">
                        <small>{{ trans('hams/assets.name_hint') }}</small>
                    </label>
                </details>
                @if ($preview)
                    <section class="register-preview" aria-labelledby="register-preview-title">
                        <h3 id="register-preview-title">{{ trans('hams/assets.preview_title') }}</h3>
                        <p>{{ trans('hams/assets.preview_intro', ['count' => count($preview['rows'])]) }}</p>
                        <table class="preview-table">
                            <thead><tr><th scope="col">{{ trans('hams/assets.room') }}</th><th scope="col">{{ trans('hams/assets.tag') }}</th></tr></thead>
                            <tbody>
                                @foreach ($preview['rows'] as $row)
                                    <tr><td>{{ $row['room'] }}</td><td>{{ $row['tag'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                        <small>{{ trans('hams/assets.preview_change') }}</small>
                        <input type="hidden" name="confirmed" value="{{ $preview['rooms'] }}">
                    </section>
                @endif
                <div class="filter-actions">
                    <button class="button primary">{{ $preview ? trans('hams/assets.preview_confirm', ['count' => count($preview['rows'])]) : trans('hams/assets.register') }}</button>
                    <a class="button" href="{{ route($listRoute) }}">{{ trans('hams/locations.cancel') }}</a>
                </div>
            </form>
        @endif
    </section>
@stop
