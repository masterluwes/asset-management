@props(['asset'])
{{-- The one badge of an asset, from its state (HamsRepairs): red to send for repair, amber in repair, brown missing, grey
     retired, else its status in green. A broken TV must not look fine because its status is still "In use". --}}
@if (in_array($asset->state, ['send', 'repair', 'missing'], true))
    <span class="inventory-condition" data-tone="{{ ['send' => 'danger', 'repair' => 'warning', 'missing' => 'missing'][$asset->state] }}">{{ trans('hams/repairs.states.'.$asset->state) }}</span>
@else
    <x-hams-asset-status :asset="$asset" />
@endif
