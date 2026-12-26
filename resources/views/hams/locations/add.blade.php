@extends('hams.shell')
@php($title = trans($several ? 'hams/locations.add_range' : 'hams/locations.add_room'))
@section('title', $title)
@section('crumbs')<a href="{{ route('hams.locations.index') }}">{{ trans('hams/locations.title') }}</a> / @endsection
@section('shell')
        <main id="main" class="property-main">
            @include('hams.partials.top-error', ['beside' => ['floor_id', 'type', 'number', 'name', 'from', 'to', 'room_class_id', 'new_type_name', 'new_type_copy']])
            <div class="page-head"><h1>{{ $title }}</h1></div>
            <p class="location-intro">{{ trans($several ? 'hams/locations.add_range_hint' : 'hams/locations.add_room_hint') }}</p>

            @if ($preview)
                <section class="panel" id="range-preview">
                    <header class="panel-head"><h2>{{ trans('hams/locations.preview_title', ['from' => $preview['from'], 'to' => $preview['to'], 'floor' => $preview['floor']->name]) }}</h2></header>
                    <div class="property-fields">
                        <p role="status"><strong>{{ trans('hams/locations.will_create', ['count' => count($preview['new'])]) }}</strong> &middot; {{ trans('hams/locations.types.'.$preview['type']) }}@if ($preview['class_name']) &middot; {{ $preview['class_name'] }}@endif</p>
                        @if ($preview['new'])<p class="room-list">{{ implode(', ', $preview['new']) }}</p>@endif
                        @if ($preview['skipped'])
                            <p><strong>{{ trans('hams/locations.will_skip') }}</strong></p>
                            <p class="room-list">{{ implode(', ', $preview['skipped']) }}</p>
                        @endif
                        <form method="post" action="{{ route('hams.locations.rooms.range') }}" class="filter-actions">
                            @csrf
                            @foreach (['floor_id' => $preview['floor']->id, 'from' => $preview['from'], 'to' => $preview['to'], 'type' => $preview['type'], ...$preview['choice'], 'confirm' => 1] as $name => $value)
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                            @endforeach
                            <button class="button primary" @disabled(! $preview['new'])>{{ trans('hams/locations.confirm_range', ['count' => count($preview['new'])]) }}</button>
                            <a class="button" href="{{ route('hams.locations.index', ['floor' => $floor->id]) }}">{{ trans('hams/locations.cancel') }}</a>
                        </form>
                    </div>
                </section>
            @endif

            <div class="add-rooms">
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans($preview ? 'hams/locations.change_range' : 'hams/locations.room_details') }}</h2></header>
                    <form method="post" action="{{ route($several ? 'hams.locations.rooms.range' : 'hams.locations.rooms.store') }}" class="property-fields" @if ($several) data-busy="{{ trans('hams.form_wait') }}" @endif>
                        @csrf
                        <div class="formgrid">
                            @include('hams.locations.floor-select')
                            @include('hams.locations.type-select', ['sent' => $errors->any(), 'current' => null])
                            @if ($several)
                                @foreach (['from', 'to'] as $end)
                                    <label>{{ trans('hams/locations.'.$end) }}
                                        <input name="{{ $end }}" type="number" min="1" max="99999" required value="{{ is_string(old($end)) ? old($end) : $preview[$end] ?? '' }}" @error($end) aria-invalid="true" @enderror>
                                        @error($end)<span class="error">{{ $message }}</span>@enderror
                                    </label>
                                @endforeach
                            @else
                                <label>{{ trans('hams/locations.room_number') }}
                                    <input name="number" required maxlength="20" autocomplete="off" value="{{ is_string(old('number')) ? old('number') : '' }}" @error('number') aria-invalid="true" @enderror>
                                    @error('number')<span class="error">{{ $message }}</span>@enderror
                                </label>
                                <label>{{ trans('hams/locations.room_name') }}
                                    <input name="name" maxlength="100" autocomplete="off" value="{{ is_string(old('name')) ? old('name') : '' }}" @error('name') aria-invalid="true" @enderror>
                                    <small>{{ trans('hams/locations.room_name_hint') }}</small>
                                    @error('name')<span class="error">{{ $message }}</span>@enderror
                                </label>
                            @endif
                        </div>
                        @include('hams.locations.class-choice', ['sent' => $errors->any()])
                        <div class="filter-actions">
                            {{-- With a preview, the main button is the one that confirms it. --}}
                            <button class="button {{ $preview ? '' : 'primary' }}">{{ trans($several ? 'hams/locations.preview' : 'hams/locations.add_room') }}</button>
                            <a class="button" href="{{ route('hams.locations.index', ['floor' => $floor->id]) }}">{{ trans('hams/locations.cancel') }}</a>
                        </div>
                    </form>
                </section>
                {{-- public/hams/properties.js shows the list of the chosen room type, or of the type a new one copies. --}}
                <section class="panel type-holds" data-type-holds aria-live="polite">
                    <header class="panel-head"><h2>{{ trans('hams/room-classes.holds_title') }}</h2></header>
                    <div class="property-fields">
                        <p data-holds="">{{ trans('hams/room-classes.holds_pick') }}</p>
                        <p data-holds="space" hidden>{{ trans('hams/room-classes.holds_no_type') }}</p>
                        <p data-holds="new" hidden>{{ trans('hams/room-classes.holds_new') }}</p>
                        @foreach ($roomClasses->union($usualClasses) as $value => $choice)
                            <div data-holds="{{ $value }}" @if ($choice->kitchen) data-has-kitchen @endif hidden>
                                <p><strong>{{ $choice->label }}</strong></p>
                                @include('hams.locations.holds', ['areas' => $choice->areas])
                            </div>
                        @endforeach
                        <div data-holds-kitchen hidden>@include('hams.locations.holds', ['areas' => $kitchen])</div>
                        <p><small>{{ trans('hams/room-classes.holds_note') }}</small></p>
                    </div>
                </section>
            </div>
        </main>
@stop
