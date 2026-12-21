@extends('hams.assets.layout')
@section('title', trans('hams/assets.edit'))
@section('crumbs')<a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->asset_tag }}</a> / @endsection
@section('page')
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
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
                    <input name="serial" id="serial" maxlength="191" value="{{ (is_string(old('serial')) ? old('serial') : $asset->serial) }}" autocomplete="off" @error('serial') aria-invalid="true" @enderror>
                    @error('serial')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams/assets.old_label') }}
                    <input name="old_label" id="old_label" maxlength="100" value="{{ (is_string(old('old_label')) ? old('old_label') : $asset->hams_old_label) }}" autocomplete="off">
                </label>
            </div>
            <label>{{ trans('hams/assets.notes') }}
                <textarea name="notes" id="notes" maxlength="2000" rows="3">{{ (is_string(old('notes')) ? old('notes') : $asset->notes) }}</textarea>
            </label>

            <h3>{{ trans('hams/assets.purchase') }}</h3>
            <div class="formgrid">
                <label>{{ trans('hams/assets.purchase_date') }}
                    <input type="date" name="purchase_date" id="purchase_date" max="{{ now()->toDateString() }}"
                        value="{{ (is_string(old('purchase_date')) ? old('purchase_date') : $asset->purchase_date) }}" @error('purchase_date') aria-invalid="true" @enderror>
                    <small>{{ trans('hams/assets.purchase_date_hint') }}</small>
                    @error('purchase_date')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams/assets.cost') }}
                    <input type="number" name="purchase_cost" id="purchase_cost" min="0" max="99999999.99" step="0.01" inputmode="decimal"
                        value="{{ (is_string(old('purchase_cost')) ? old('purchase_cost') : $asset->purchase_cost) }}" @error('purchase_cost') aria-invalid="true" @enderror>
                    <small>{{ trans('hams/assets.cost_hint') }}</small>
                    @error('purchase_cost')<span class="error">{{ $message }}</span>@enderror
                </label>
            </div>
            <label>{{ trans('hams/assets.supplier') }}
                <select name="supplier_id" id="supplier_id" @error('supplier_id') aria-invalid="true" @enderror>
                    <option value="">{{ trans('hams/assets.choose_supplier') }}</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $asset->supplier_id) === (int) $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
                <small>{{ trans('hams/assets.supplier_hint') }}</small>
                @error('supplier_id')<span class="error">{{ $message }}</span>@enderror
            </label>
            <div class="formgrid">
                <label>{{ trans('hams/assets.order_number') }}
                    <input name="order_number" id="order_number" maxlength="191" autocomplete="off"
                        value="{{ (is_string(old('order_number')) ? old('order_number') : $asset->order_number) }}">
                    <small>{{ trans('hams/assets.order_number_hint') }}</small>
                </label>
                <label>{{ trans('hams/assets.warranty_months_label') }}
                    <input type="number" name="warranty_months" id="warranty_months" min="0" max="240" step="1" inputmode="numeric"
                        value="{{ (is_string(old('warranty_months')) ? old('warranty_months') : $asset->warranty_months) }}" @error('warranty_months') aria-invalid="true" @enderror>
                    <small>{{ trans('hams/assets.warranty_hint') }}</small>
                    @error('warranty_months')<span class="error">{{ $message }}</span>@enderror
                </label>
            </div>

            <label>{{ trans('hams/assets.photo') }}
                @if ($photo)<img class="asset-photo-current" src="{{ $photo }}" alt="{{ trans('hams/assets.photo_alt', ['asset' => $asset->name ?: $asset->model]) }}">@endif
                <input type="file" name="image" id="image" accept="image/*" @error('image') aria-invalid="true" @enderror>
                <small>{{ trans('hams/assets.photo_hint') }}</small>
                @error('image')<span class="error">{{ $message }}</span>@enderror
            </label>
            <div class="filter-actions">
                <button class="button primary">{{ trans('hams/assets.save') }}</button>
                <a class="button" href="{{ route('hams.assets.show', $asset->id) }}">{{ trans('hams/locations.cancel') }}</a>
            </div>
        </form>
    </section>
@stop
