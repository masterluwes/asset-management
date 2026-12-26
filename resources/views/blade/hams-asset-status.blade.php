@props(['asset'])
{{-- An asset's status as a colored badge: green in service, amber in repair or retired, red defective. In repair is any
     status that is not deployable, pending or archived, e.g. "For maintenance", as the dashboard counts it. --}}
@php
    $name = mb_strtolower(trim((string) $asset->status));
    $inRepair = $name === 'for repair' || ($name !== '' && ! $asset->deployable && ! $asset->pending && ! $asset->retired);
    $tone = $name === 'defective' ? 'danger' : ($inRepair ? 'warning' : null);
@endphp
<span class="inventory-condition" data-working="{{ $asset->retired ? 'false' : 'true' }}" @if ($tone) data-tone="{{ $tone }}" @endif>{{ $asset->status }}</span>
