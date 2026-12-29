@extends('hams.assets.layout')
@push('head')<script defer src="{{ asset('hams/asset-form.js') }}?v={{ filemtime(public_path('hams/asset-form.js')) }}"></script>@endpush
@section('title', trans('hams/assets.edit'))
@section('crumbs')<a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->asset_tag }}</a> / @endsection
@section('page')
    @include('hams.partials.top-error', ['beside' => ['category_id', 'model_id', '_snipeit_*', 'name', 'status_id', 'serial', 'old_label', 'notes', 'department_id', 'purchase_date', 'installed_on', 'purchase_cost', 'useful_life_years', 'order_number', 'supplier', 'warranty_months', 'photo', 'area']])
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.details') }}</h2></header>
        <form method="post" action="{{ route('hams.assets.update', $asset->id) }}" class="property-fields" enctype="multipart/form-data">
            @csrf @method('PATCH')
            <input type="hidden" name="version" value="{{ (is_string(old('version')) ? old('version') : $version) }}">
            <div class="tag-preview">
                <span>{{ trans('hams/assets.tag') }}</span>
                <strong>{{ $asset->asset_tag }}</strong>
                <small>{{ trans('hams/assets.tag_locked') }}</small>
            </div>
            {{-- TI2-181: the same three groups as the register form; rooms change by Move, not here. --}}
            <fieldset class="form-section">
                <legend>{{ trans('hams/assets.group_what') }}</legend>
                <small>{{ trans('hams/assets.group_what_hint') }}</small>
                @include('hams.assets.model-picker', ['current' => $asset])
                <label>{{ trans('hams/assets.name') }}
                    <input name="name" maxlength="255" value="{{ (is_string(old('name')) ? old('name') : $asset->name) }}" @error('name') aria-invalid="true" @enderror>
                    @error('name')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams/assets.status') }}
                    <select name="status_id" required @error('status_id') aria-invalid="true" @enderror>
                        <option value="">{{ trans('hams/assets.choose_status') }}</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->id }}" @selected((int) old('status_id', $asset->status_id) === (int) $status->id)>{{ $status->name }}</option>
                        @endforeach
                    </select>
                    @if ($inRepair)<small>{{ trans('hams/repairs.status_locked') }}</small>@endif
                    @error('status_id')<span class="error">{{ $message }}</span>@enderror
                </label>
                <div class="formgrid">
                    <label>{{ trans('hams/assets.serial') }}
                        <input name="serial" id="serial" maxlength="191" value="{{ (is_string(old('serial')) ? old('serial') : $asset->serial) }}" autocomplete="off" @error('serial') aria-invalid="true" @enderror>
                        @error('serial')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <label>{{ trans('hams/assets.old_label') }}
                        <input name="old_label" id="old_label" maxlength="100" value="{{ (is_string(old('old_label')) ? old('old_label') : $asset->hams_old_label) }}" autocomplete="off" @error('old_label') aria-invalid="true" @enderror>
                        @error('old_label')<span class="error">{{ $message }}</span>@enderror
                    </label>
                </div>
                <label>{{ trans('hams/assets.notes') }}
                    <textarea name="notes" id="notes" maxlength="2000" rows="3" @error('notes') aria-invalid="true" @enderror>{{ (is_string(old('notes')) ? old('notes') : $asset->notes) }}</textarea>
                    @error('notes')<span class="error">{{ $message }}</span>@enderror
                </label>
            </fieldset>
            <fieldset class="form-section">
                <legend>{{ trans('hams/assets.group_where') }}</legend>
                <small>{{ trans('hams/assets.group_where_edit_hint') }}</small>
                @include('hams.assets.department-select', ['current' => $asset->hams_department_id])
                @include('hams.assets.area-select', ['current' => $asset->hams_area])
            </fieldset>
            @include('hams.assets.purchase-fields')
            <div class="filter-actions">
                <button class="button primary">{{ trans('hams/assets.save') }}</button>
                <a class="button" href="{{ route('hams.assets.show', $asset->id) }}">{{ trans('hams/locations.cancel') }}</a>
            </div>
        </form>
    </section>
@stop
