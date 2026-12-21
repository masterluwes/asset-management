{{-- TI2-181: purchase details, as on Snipe-IT's asset form. $asset is set when editing. --}}
@php
    $value = fn (string $field, $current = null) => is_string(old($field)) ? old($field) : $current;
    $current = $asset ?? null;
@endphp
<fieldset class="purchase-fields">
    <legend>{{ trans('hams/assets.purchase') }}</legend>
    <div class="formgrid">
        <label>{{ trans('hams/assets.purchase_date') }}
            <input type="date" name="purchase_date" max="{{ now()->toDateString() }}" value="{{ $value('purchase_date', $current?->purchase_date ? substr($current->purchase_date, 0, 10) : null) }}" @error('purchase_date') aria-invalid="true" @enderror>
            @error('purchase_date')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.purchase_cost', ['currency' => $snipeSettings->default_currency]) }}
            <input type="number" name="purchase_cost" min="0" step="0.01" inputmode="decimal" value="{{ $value('purchase_cost', $current?->purchase_cost) }}" @error('purchase_cost') aria-invalid="true" @enderror>
            @error('purchase_cost')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.supplier') }}
            <input name="supplier" maxlength="255" list="hams-suppliers" autocomplete="off" value="{{ $value('supplier', $current?->supplier) }}" @error('supplier') aria-invalid="true" @enderror>
            <datalist id="hams-suppliers">@foreach ($suppliers as $supplier)<option value="{{ $supplier }}">@endforeach</datalist>
            <small>{{ trans('hams/assets.supplier_hint') }}</small>
            @error('supplier')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>{{ trans('hams/assets.warranty_months') }}
            <input type="number" name="warranty_months" min="0" max="240" step="1" value="{{ $value('warranty_months', $current?->warranty_months) }}" @error('warranty_months') aria-invalid="true" @enderror>
            @error('warranty_months')<span class="error">{{ $message }}</span>@enderror
        </label>
    </div>
</fieldset>
