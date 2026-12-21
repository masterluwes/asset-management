@extends('hams.assets.layout')
@section('title', trans('hams/assets.edit'))
@section('crumbs')<a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->asset_tag }}</a> / @endsection
@section('page')
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.details') }}</h2></header>
        <form method="post" action="{{ route('hams.assets.update', $asset->id) }}" class="property-fields">
            @csrf @method('PATCH')
            <input type="hidden" name="version" value="{{ (is_string(old('version')) ? old('version') : $version) }}">
            <div class="tag-preview">
                <span>{{ trans('hams/assets.tag') }}</span>
                <strong>{{ $asset->asset_tag }}</strong>
                <small>{{ trans('hams/assets.tag_locked') }}</small>
            </div>
            <label>{{ trans('hams/assets.model') }}
                <select name="model_id" required @error('model_id') aria-invalid="true" @enderror>
                    <option value="">{{ trans('hams/assets.choose_model') }}</option>
                    @foreach ($models->groupBy('type') as $type => $choices)
                        <optgroup label="{{ $type }}">
                            @foreach ($choices as $choice)
                                <option value="{{ $choice->id }}" @selected((int) old('model_id', $asset->model_id) === (int) $choice->id)>{{ $choice->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @error('model_id')<span class="error">{{ $message }}</span>@enderror
            </label>
            @include('hams.assets.department-select', ['current' => $asset->hams_department_id])
            <label>{{ trans('hams/assets.name') }}
                <input name="name" maxlength="255" value="{{ (is_string(old('name')) ? old('name') : $asset->name) }}">
            </label>
            <label>{{ trans('hams/assets.status') }}
                <select name="status_id" required @error('status_id') aria-invalid="true" @enderror>
                    <option value="">{{ trans('hams/assets.choose_status') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->id }}" @selected((int) old('status_id', $asset->status_id) === (int) $status->id)>{{ $status->name }}</option>
                    @endforeach
                </select>
                @error('status_id')<span class="error">{{ $message }}</span>@enderror
            </label>
            <div class="formgrid">
                <label>{{ trans('hams/assets.serial') }}
                    <input name="serial" maxlength="191" value="{{ (is_string(old('serial')) ? old('serial') : $asset->serial) }}" autocomplete="off" @error('serial') aria-invalid="true" @enderror>
                    @error('serial')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams/assets.old_label') }}
                    <input name="old_label" maxlength="100" value="{{ (is_string(old('old_label')) ? old('old_label') : $asset->hams_old_label) }}" autocomplete="off">
                </label>
            </div>
            @include('hams.assets.purchase-fields')
            <label>{{ trans('hams/assets.notes') }}
                <textarea name="notes" maxlength="2000" rows="3">{{ (is_string(old('notes')) ? old('notes') : $asset->notes) }}</textarea>
            </label>
            <div class="filter-actions">
                <button class="button primary">{{ trans('hams/assets.save') }}</button>
                <a class="button" href="{{ route('hams.assets.show', $asset->id) }}">{{ trans('hams/locations.cancel') }}</a>
            </div>
        </form>
    </section>
@stop
