@extends('hams.shell')
@section('title', trans('hams/departments.types.add'))
@section('crumbs')<a href="{{ route('hams.asset-types.index') }}">{{ trans('hams/departments.types.title') }}</a> / @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}"><script defer src="{{ asset('hams/rooms.js') }}?v={{ filemtime(public_path('hams/rooms.js')) }}"></script>@endpush
@php
    $value = fn (string $field) => is_string(old($field)) ? old($field) : '';
    $picked = $value('type_id') ?: (string) request()->query('type', 'new');
@endphp
@section('shell')
        <main id="main" class="property-main">
            @include('hams.partials.top-error', ['beside' => ['type_id', 'name', 'code', 'area', 'model', 'maker']])
            <div class="page-head"><div class="page-title"><h1>{{ trans('hams/departments.types.add') }}</h1><p class="page-subtitle">{{ trans('hams/departments.types.add_intro') }}</p></div></div>
            <form method="post" action="{{ route('hams.asset-types.store') }}" class="panel property-fields shared-asset" data-shared-asset>
                @csrf
                <label>{{ trans('hams/departments.types.which') }}
                    <select name="type_id" required @error('type_id') aria-invalid="true" @enderror>
                        <option value="new" @selected($picked === 'new')>{{ trans('hams/departments.types.which_new') }}</option>
                        @foreach ($types as $type)<option value="{{ $type->id }}" @selected($picked === (string) $type->id)>{{ $type->name }}</option>@endforeach
                    </select>
                    @error('type_id')<span class="error">{{ $message }}</span>@enderror
                </label>
                <div class="formgrid" data-new-only>
                    <label>{{ trans('hams/departments.types.name') }}<input name="name" required maxlength="100" value="{{ $value('name') }}" @error('name') aria-invalid="true" @enderror><small>{{ trans('hams/departments.types.name_hint') }}</small>@error('name')<span class="error">{{ $message }}</span>@enderror</label>
                    <label>{{ trans('hams/departments.types.code') }}<input name="code" required maxlength="4" pattern="[A-Za-z]{2,4}" title="{{ trans('hams/departments.code_format') }}" autocapitalize="characters" autocomplete="off" value="{{ $value('code') }}" @error('code') aria-invalid="true" @enderror><small>{{ trans('hams/departments.types.code_hint') }}</small>@error('code')<span class="error">{{ $message }}</span>@enderror</label>
                    <label>{{ trans('hams/departments.types.area') }}
                        <select name="area" @error('area') aria-invalid="true" @enderror><option value="">{{ trans('hams/departments.types.no_area') }}</option>@foreach (\App\Helpers\HamsRoomTypes::AREAS as $area)<option value="{{ $area }}" @selected(old('area') === $area)>{{ trans('hams/room-classes.areas.'.$area) }}</option>@endforeach</select>
                        @error('area')<span class="error">{{ $message }}</span>@enderror
                    </label>
                </div>
                <div class="formgrid">
                    <label>{{ trans('hams/departments.types.model') }}<input name="model" required maxlength="255" value="{{ $value('model') }}" @error('model') aria-invalid="true" @enderror><small>{{ trans('hams/departments.types.model_hint') }}</small>@error('model')<span class="error">{{ $message }}</span>@enderror</label>
                    <label>{{ trans('hams/departments.types.maker') }}<input name="maker" maxlength="255" value="{{ $value('maker') }}" @error('maker') aria-invalid="true" @enderror>@error('maker')<span class="error">{{ $message }}</span>@enderror</label>
                </div>
                <div class="filter-actions"><button class="button primary">{{ trans('hams/departments.types.add') }}</button><a class="button" href="{{ route('hams.asset-types.index') }}">{{ trans('general.cancel') }}</a></div>
            </form>
        </main>
@stop
