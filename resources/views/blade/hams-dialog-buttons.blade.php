{{-- The last row of a form in x-hams-dialog: Cancel, then the one button that saves. --}}
@props(['label', 'danger' => false])
<div class="dialog-actions">
    <button type="button" class="button" data-close>{{ trans('general.cancel') }}</button>
    <button @class(['button', $danger ? 'danger' : 'primary'])>{{ $label }}</button>
</div>
