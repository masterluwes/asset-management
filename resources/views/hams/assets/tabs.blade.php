{{-- Details and Condition tabs of one asset; the Condition tab is for the Property Admin only (TI2-171). --}}
@if (auth()->user()->hamsRole() === 'property')
    <nav class="filter-actions asset-tabs" aria-label="{{ trans('hams/assets.asset_tabs') }}">
        @foreach (['show' => 'details', 'condition' => 'condition'] as $route => $label)
            <a class="button {{ request()->routeIs('hams.assets.'.$route) ? 'primary' : '' }}" href="{{ route('hams.assets.'.$route, $assetId) }}"
               @if (request()->routeIs('hams.assets.'.$route)) aria-current="page" @endif>{{ trans('hams/assets.'.$label) }}</a>
        @endforeach
    </nav>
@endif
