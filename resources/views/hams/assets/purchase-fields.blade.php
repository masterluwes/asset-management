{{-- TI2-181: the Purchase group of the asset forms, as on Snipe-IT's asset form. $asset is set when editing. --}}
@php
    $value = fn (string $field, $current = null) => is_string(old($field)) ? old($field) : $current;
    $current = $asset ?? null;
    // Old assets may have no known purchase date; an edit keeps it required once the asset has one.
    $dateRequired = (bool) $current?->purchase_date;
@endphp
<fieldset class="form-section">
    <legend>{{ trans('hams/assets.group_purchase') }}</legend>
    <small>{{ trans('hams/assets.group_purchase_hint') }}</small>
    <div class="formgrid">
        <label>{{ trans('hams/assets.purchase_date') }}
            <input type="date" name="purchase_date" id="purchase_date" max="{{ \App\Helpers\HamsTime::today() }}" @required($dateRequired) value="{{ $value('purchase_date', $current?->purchase_date ? substr($current->purchase_date, 0, 10) : null) }}" @error('purchase_date') aria-invalid="true" @enderror>
            <small>{{ trans('hams/assets.purchase_date_hint') }}</small>
            @error('purchase_date')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.installed_on') }}
            <input type="date" name="installed_on" id="installed_on" max="{{ \App\Helpers\HamsTime::today() }}" value="{{ $value('installed_on', $current?->hams_installed_on ? substr($current->hams_installed_on, 0, 10) : null) }}" @error('installed_on') aria-invalid="true" @enderror>
            @error('installed_on')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.purchase_cost', ['currency' => $snipeSettings->default_currency]) }}
            <input type="number" name="purchase_cost" id="purchase_cost" min="0" step="0.01" inputmode="decimal" value="{{ $value('purchase_cost', $current?->purchase_cost) }}" @error('purchase_cost') aria-invalid="true" @enderror>
            @error('purchase_cost')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.useful_life_years') }}
            <input type="number" name="useful_life_years" id="useful_life_years" min="1" max="50" step="1" inputmode="numeric" value="{{ $value('useful_life_years', $current?->hams_useful_life_years) }}" @if (! $current) data-needed-with-cost @endif @error('useful_life_years') aria-invalid="true" @enderror>
            <small>{{ trans('hams/assets.useful_life_hint') }}</small>
            @error('useful_life_years')<span class="error">{{ $message }}</span>@enderror
        </label>
        {{-- public/hams/asset-form.js fills this in once the date, cost and useful life are known. --}}
        <p class="value-preview" role="status" data-value-preview data-currency="{{ $snipeSettings->default_currency }}" data-text="{{ trans('hams/assets.value_preview') }}" data-done="{{ trans('hams/assets.value_preview_done') }}" data-needs-date="{{ trans('hams/assets.value_needs_date') }}"></p>
        <label>{{ trans('hams/assets.order_number') }}
            <input name="order_number" id="order_number" maxlength="191" autocomplete="off" value="{{ $value('order_number', $current?->order_number) }}" @error('order_number') aria-invalid="true" @enderror>
            @error('order_number')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.supplier') }}
            <input name="supplier" id="supplier" maxlength="255" list="hams-suppliers" autocomplete="off" value="{{ $value('supplier', $current?->supplier) }}" @error('supplier') aria-invalid="true" @enderror>
            <datalist id="hams-suppliers">@foreach ($suppliers as $supplier)<option value="{{ $supplier }}">@endforeach</datalist>
            <small>{{ trans('hams/assets.supplier_hint') }}</small>
            @error('supplier')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.warranty_months') }}
            <input type="number" name="warranty_months" id="warranty_months" min="0" max="240" step="1" value="{{ $value('warranty_months', $current?->warranty_months) }}" @error('warranty_months') aria-invalid="true" @enderror>
            @error('warranty_months')<span class="error">{{ $message }}</span>@enderror
        </label>
    </div>
    <label>{{ trans('hams/assets.photo') }}
        <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp" @error('photo') aria-invalid="true" @enderror>
        <small>{{ trans($current?->image ? 'hams/assets.photo_replace_hint' : 'hams/assets.photo_hint') }}</small>
        @if ($heldPhoto ?? false)<input type="hidden" name="keep_photo" value="1"><small>{{ trans('hams/assets.photo_kept') }}</small>@endif
        @error('photo')<span class="error">{{ $message }}</span>@enderror
    </label>
</fieldset>
