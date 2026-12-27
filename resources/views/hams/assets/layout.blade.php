{{-- Asset pages and My profile: the HAMS shell with feedback and the page heading from @section('title'); optional
     @section('subtitle') under it and @section('actions') beside it. --}}
@extends('hams.shell')
@push('head')<link rel="stylesheet" href="{{ asset('hams/asset-pages.css') }}?v={{ filemtime(public_path('hams/asset-pages.css')) }}">@endpush
@section('shell')
    <main id="main" class="property-main">
        @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
        <div class="page-head">
            @hasSection('subtitle')
                <div class="page-title"><h1>@yield('title')</h1><p class="page-subtitle">@yield('subtitle')</p></div>
            @else
                <h1>@yield('title')</h1>
            @endif
            {{-- The asset tabs have their own line under the name; the property is in the menu and under All details. --}}
            @if (($property ?? null) && ! $__env->hasSection('subtitle'))<span>{{ $property->name }} &middot; {{ $property->property_code }}</span>@endif
            @hasSection('actions')<div class="page-actions">@yield('actions')</div>@endif
        </div>
        @yield('page')
    </main>
@stop
