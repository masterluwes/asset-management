@extends('hams.assets.layout')
@section('title', trans('hams/assets.register'))
@section('crumbs')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endsection
@section('page')
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.register_details') }}</h2></header>
        @if ($models->isEmpty())
            <div class="empty"><strong>{{ trans('hams/assets.no_models') }}</strong><p>{{ trans('hams/assets.no_models_hint') }}</p></div>
        @else
            <form method="post" action="{{ route('hams.assets.store') }}" class="property-fields">
                @csrf
                <div class="tag-preview">
                    <span>{{ trans('hams/assets.tag') }}</span>
                    <strong>{{ $nextTag }}</strong>
                    <small>{{ trans('hams/assets.tag_hint') }}</small>
                </div>
                <label>{{ trans('hams/assets.model') }}
                    <select name="model_id" required @error('model_id') aria-invalid="true" @enderror>
                        <option value="">{{ trans('hams/assets.choose_model') }}</option>
                        @foreach ($models->groupBy('type') as $type => $choices)
                            <optgroup label="{{ $type }}">
                                @foreach ($choices as $choice)
                                    <option value="{{ $choice->id }}" @selected((int) old('model_id') === (int) $choice->id)>{{ $choice->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('model_id')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams/assets.name') }}
                    <input name="name" maxlength="255" value="{{ (is_string(old('name')) ? old('name') : '') }}">
                    <small>{{ trans('hams/assets.name_hint') }}</small>
                </label>
                <div class="formgrid">
                    <label>{{ trans('hams/assets.floor') }}
                        <select data-floor-picker>
                            <option value="">{{ trans('hams/assets.any_floor') }}</option>
                            @foreach ($floors as $floor)
                                <option value="{{ $floor->id }}">{{ $floor->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.room') }}
                        <select name="room_id" data-room-picker required @error('room_id') aria-invalid="true" @enderror>
                            <option value="">{{ trans('hams/assets.choose_room') }}</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id }}" data-floor="{{ $room->parent_id }}" @selected((int) old('room_id') === (int) $room->id)>{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ' · '.$room->name : '' }}{{ $room->hams_out_of_service ? ' ('.trans('hams/locations.out_of_service').')' : '' }}</option>
                            @endforeach
                        </select>
                        @error('room_id')<span class="error">{{ $message }}</span>@enderror
                    </label>
                </div>
                <label>{{ trans('hams/assets.status') }}
                    <select name="status_id" required @error('status_id') aria-invalid="true" @enderror>
                        <option value="">{{ trans('hams/assets.choose_status') }}</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->id }}" @selected((int) old('status_id') === (int) $status->id)>{{ $status->name }}</option>
                        @endforeach
                    </select>
                    @error('status_id')<span class="error">{{ $message }}</span>@enderror
                </label>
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
                <div class="filter-actions">
                    <button class="button primary">{{ trans('hams/assets.register') }}</button>
                    <a class="button" href="{{ route('hams.assets.index') }}">{{ trans('hams/locations.cancel') }}</a>
                </div>
            </form>
        @endif
    </section>
@stop
