{{-- Shows once assets are ticked in a table (public/hams/asset-list.js); the checkboxes belong to this form. --}}
<form method="post" action="{{ route('hams.assets.send') }}" id="registry-ticked" class="ticked-bar" data-ticked data-selected="{{ trans('hams/repairs.selected') }}" data-send-text="{{ trans('hams/repairs.send_count') }}" data-labels="{{ route('hams.assets.labels.print') }}" hidden>
    @csrf
    <strong data-count role="status"></strong>
    <button type="button" class="ticked-clear" data-clear>{{ trans('hams/repairs.clear') }}</button>
    <button type="button" class="button" data-print-labels>{{ trans('hams/repairs.print_labels') }}</button>
    <button class="button primary"><i class="fas fa-wrench" aria-hidden="true"></i><span data-send-label>{{ trans('hams/repairs.send') }}</span></button>
</form>
