{{-- Shows once assets are ticked in a table (public/hams/asset-list.js); the checkboxes belong to this form. --}}
<form id="registry-ticked" class="ticked-bar" data-ticked data-selected="{{ trans('hams/repairs.selected') }}" data-labels="{{ route('hams.assets.labels.print') }}" hidden>
    <strong data-count role="status"></strong>
    <button type="button" class="ticked-clear" data-clear>{{ trans('hams/repairs.clear') }}</button>
    <button type="button" class="button primary" data-print-labels>{{ trans('hams/repairs.print_labels') }}</button>
</form>
