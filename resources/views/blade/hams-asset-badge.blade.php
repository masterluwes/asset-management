@props(['asset'])
{{-- The main badge of an asset: the problem its latest inspection found, else its status. A broken TV must not look fine
     because its status is still "In use". A retired asset stays Retired. --}}
@if (in_array($asset->condition, ['defective', 'missing'], true) && ! $asset->retired)
    <span class="inventory-condition" data-tone="{{ $asset->condition === 'missing' ? 'missing' : 'danger' }}">{{ trans('hams/inspections.results.'.$asset->condition) }}</span>
@else
    <x-hams-asset-status :asset="$asset" />
@endif
