{{-- Tabs of one asset (TI2-185): Overview, History and Files for everyone of the property; Condition for the Property Admin only (TI2-171). --}}
@php
    $assetTabs = ['show' => 'overview', 'history' => 'history'];
    if (auth()->user()->hamsRole() === 'property') {
        $assetTabs['condition'] = 'condition';
    }
    $assetTabs['files'] = 'files';
@endphp
<nav class="asset-tabs" aria-label="{{ trans('hams/assets.asset_tabs') }}">
    @foreach ($assetTabs as $route => $label)
        <a href="{{ route('hams.assets.'.$route, $assetId) }}"
           @if (request()->routeIs('hams.assets.'.$route)) aria-current="page" @endif>{{ trans('hams/assets.'.$label) }}</a>
    @endforeach
</nav>
