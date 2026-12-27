@extends('hams.assets.layout')
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}"><script defer src="{{ asset('hams/departments.js') }}"></script><script defer src="{{ asset('hams/asset-form.js') }}?v={{ filemtime(public_path('hams/asset-form.js')) }}"></script>@endpush
@section('title', trans('hams/assets.register'))
@section('crumbs')<a href="{{ route($listRoute) }}">{{ trans($listRoute === 'hams.assets.index' ? 'hams/assets.title' : 'hams/assets.rooms_title') }}</a> / @endsection
@section('page')
    @php
        // Errors shown beside their field are not repeated in the banner; forms.js already sums them up at the top.
        $besideFields = ['category_id', 'model_id', 'department_id', 'room_ids', 'serial', 'purchase_date', 'installed_on', 'purchase_cost', 'useful_life_years',
            'order_number', 'supplier', 'warranty_months', 'photo', 'area', ...collect($specSets)->collapse()->pluck('db_column')];
        $elsewhere = collect($errors->keys())->diff($besideFields);
    @endphp
    @if ($elsewhere->isNotEmpty())<p class="feedback error" role="alert">{{ $errors->first($elsewhere->first()) }}</p>@endif
    @php
        $preview = session('preview');
        $chosen = array_map('strval', array_filter((array) old('room_ids', []), 'is_scalar'));
    @endphp
    {{-- Room first: what the chosen room usually has, each with "Added" or Add. Anything else is the form below. --}}
    @if ($floors->isNotEmpty() && $models->isNotEmpty())
        <section class="panel room-first">
            <form method="get" action="{{ route('hams.assets.create') }}" class="room-first-pick">
                <label>{{ trans('hams/assets.room_first') }}
                    <select name="room" required>
                        <option value="">{{ trans('hams/assets.choose_room') }}</option>
                        @foreach ($floors as $floor)
                            <optgroup label="{{ ctype_digit((string) $floor->name) ? trans('hams/assets.floor_label', ['floor' => $floor->name]) : $floor->name }}">
                                @foreach ($rooms->where('parent_id', $floor->id) as $choice)<option value="{{ $choice->id }}" @selected($room?->id === $choice->id)>{{ $choice->hams_room_number }}{{ $choice->name !== $choice->hams_room_number ? ' · '.$choice->name : '' }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select></label>
                <button class="button">{{ trans('hams/assets.room_show') }}</button>
                <a class="button" href="{{ route('hams.assets.create-by-class') }}"><i class="fas fa-layer-group" aria-hidden="true"></i>{{ trans('hams/room-classes.register_link') }}</a>
            </form>
            @if ($usual->isNotEmpty())
                <h2>{{ trans($usual->sum('to_add') ? 'hams/assets.room_usual' : 'hams/assets.room_usual_none', ['number' => $room->hams_room_number]) }}</h2>
                <ul class="room-usual">
                    @foreach ($usual as $row)
                        <li>
                            @if ($row->to_add)
                                <a class="button small" href="{{ route('hams.assets.create', array_filter(['room' => $room->id, 'model' => $row->model_id, 'area' => $row->area])) }}#asset-details"><i class="fas fa-plus" aria-hidden="true"></i>{{ $row->type }}@if ($row->to_add > 1 || $row->assets->isNotEmpty()) <small>{{ trans('hams/assets.room_partly', ['count' => $row->assets->count(), 'total' => $row->wanted]) }}</small>@endif<span class="sr-only"> {{ trans('hams/rooms.add') }}</span></a>
                            @else
                                <span class="room-done"><i class="fas fa-check" aria-hidden="true"></i>{{ $row->type }} <small>{{ trans($row->assets->isEmpty() ? 'hams/rooms.not_here' : 'hams/assets.room_done') }}</small></span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
    <section class="panel register-panel register-wide" id="asset-details">
        <header class="panel-head"><h2>{{ $room ? trans('hams/assets.adding_to', ['number' => $room->hams_room_number]) : trans('hams/assets.register_details') }}</h2></header>
        @if ($models->isEmpty())
            <div class="empty"><strong>{{ trans('hams/assets.no_models') }}</strong><p>{{ trans('hams/assets.no_models_hint') }}</p>
                <p><a href="{{ route('hams.assets.request-model') }}">{{ trans('hams/assets.request_model') }}</a></p></div>
        @else
            <form method="post" action="{{ route('hams.assets.store') }}" class="property-fields" enctype="multipart/form-data">
                @csrf <input type="hidden" name="form_token" value="{{ is_string(old('form_token')) ? old('form_token') : \Illuminate\Support\Str::uuid() }}">
                @if ($room || old('from_room'))<input type="hidden" name="from_room" value="1">@endif
                {{-- TI2-182: public/hams/departments.js shows the next tag once a department and a model are chosen. --}}
                <div class="tag-preview" data-tag-preview data-property="{{ $property->property_code }}" data-numbers="{{ json_encode((object) $nextNumbers) }}">
                    <span>{{ trans('hams/assets.tag') }}</span>
                    <div aria-live="polite"><strong hidden></strong><small data-tag-pick>{{ trans('hams/departments.tag_pick') }}</small></div>
                    <small>{{ trans('hams/departments.tag_hint') }}</small>
                </div>
                @if ($preview)
                    {{-- Shown first, so the first press of Register visibly leads somewhere (TI2-29). --}}
                    <section class="register-preview" aria-labelledby="register-preview-title">
                        <div class="preview-head">
                            <h3 id="register-preview-title" role="status">{{ trans('hams/assets.preview_title') }}</h3>
                            <button class="button primary">{{ trans('hams/assets.preview_confirm', ['count' => count($preview['rows'])]) }}</button>
                        </div>
                        <p>{{ trans('hams/assets.preview_intro', ['count' => count($preview['rows'])]) }}</p>
                        <table class="preview-table">
                            <thead><tr><th scope="col">{{ trans('hams/assets.room') }}</th><th scope="col">{{ trans('hams/assets.tag') }}</th></tr></thead>
                            <tbody>
                                @foreach ($preview['rows'] as $row)
                                    <tr><td>{{ $row['room'] }}</td><td><span class="asset-tag">{{ $row['tag'] }}</span></td></tr>
                                @endforeach
                            </tbody>
                        </table>
                        <small>{{ trans('hams/assets.preview_change') }}</small>
                        <input type="hidden" name="confirmed" value="{{ $preview['rooms'] }}">
                    </section>
                @endif
                {{-- TI2-181: three titled groups, as the story asks. --}}
                <div class="register-columns">
                <div class="register-main">
                <fieldset class="form-section">
                    <legend>{{ trans('hams/assets.group_where') }}</legend>
                    <small>{{ trans('hams/assets.group_where_hint') }}</small>
                    @include('hams.assets.department-select', ['required' => true])
                    <fieldset class="room-choices" @error('room_ids') aria-invalid="true" @enderror aria-describedby="rooms-hint">
                        <legend>{{ trans('hams/assets.rooms') }}</legend>
                        <small id="rooms-hint">{{ trans('hams/assets.rooms_hint') }}</small>
                        @error('room_ids')<span class="error">{{ $message }}</span>@enderror
                        @php
                            // One floor open at a time: the first floor with a ticked room, else the first floor.
                            $roomFloors = $floors->filter(fn ($floor) => $rooms->contains('parent_id', $floor->id));
                            $openFloor = $roomFloors->first(fn ($floor) => $rooms->where('parent_id', $floor->id)->contains(fn ($room) => in_array((string) $room->id, $chosen, true)))
                                ?? $roomFloors->first();
                        @endphp
                        @if ($roomFloors->isNotEmpty())
                            <p class="rooms-ticked" data-rooms-total aria-live="polite" data-labels="{{ json_encode(['none' => trans('hams/assets.rooms_ticked_none'), 'one' => trans('hams/assets.rooms_ticked_one'), 'many' => trans('hams/assets.rooms_ticked_many')]) }}">
                                {{ count($chosen) === 0 ? trans('hams/assets.rooms_ticked_none') : (count($chosen) === 1 ? trans('hams/assets.rooms_ticked_one') : trans('hams/assets.rooms_ticked_many', ['count' => count($chosen)])) }}
                            </p>
                        @endif
                        @forelse ($roomFloors as $floor)
                            @php
                                $floorRooms = $rooms->where('parent_id', $floor->id);
                                $ticked = $floorRooms->filter(fn ($room) => in_array((string) $room->id, $chosen, true))->count();
                            @endphp
                                <details class="room-floor" name="room-floors" data-room-floor @if ($openFloor && $openFloor->id === $floor->id) open @endif>
                                    <summary><span>{{ ctype_digit((string) $floor->name) ? trans('hams/assets.floor_label', ['floor' => $floor->name]) : $floor->name }}</span>
                                        <small data-floor-ticked data-label="{{ trans('hams/assets.floor_ticked') }}" @if (! $ticked) hidden @endif>{{ trans('hams/assets.floor_ticked', ['count' => $ticked]) }}</small></summary>
                                    <label class="room-choice" data-whole-floor hidden><input type="checkbox"> <strong>{{ trans('hams/assets.whole_floor') }}</strong></label>
                                    <div class="room-grid">
                                        @foreach ($floorRooms as $room)
                                            <label class="room-choice"><input type="checkbox" name="room_ids[]" value="{{ $room->id }}" @checked(in_array((string) $room->id, $chosen, true))>
                                                <span>{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ' · '.$room->name : '' }}{{ $room->hams_out_of_service ? ' ('.trans('hams/locations.out_of_service').')' : '' }}</span></label>
                                        @endforeach
                                    </div>
                                </details>
                        @empty
                            <p>{{ trans('hams/assets.no_rooms') }}</p>
                        @endforelse
                    </fieldset>
                    @include('hams.assets.area-select')
                    <p class="status-note"><strong>{{ trans('hams/assets.status') }}:</strong> {{ trans('hams/assets.status_new') }}</p>
                </fieldset>
                <fieldset class="form-section">
                    <legend>{{ trans('hams/assets.group_what') }}</legend>
                    <small>{{ trans('hams/assets.group_what_hint') }}</small>
                    @include('hams.assets.model-picker')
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
                </fieldset>
                </div>
                @include('hams.assets.purchase-fields')
                </div>
                <div class="filter-actions">
                    {{-- With a preview, the main button is the one beside it at the top. --}}
                    <button class="button {{ $preview ? '' : 'primary' }}">{{ $preview ? trans('hams/assets.preview_confirm', ['count' => count($preview['rows'])]) : trans('hams/assets.register') }}</button>
                    <a class="button" href="{{ route($listRoute) }}">{{ trans('hams/locations.cancel') }}</a>
                </div>
            </form>
        @endif
    </section>
@stop
