{{-- Shell for the asset pages: sidebar, top bar, feedback and the page heading from @section('title'). --}}
@extends('layouts.hams')
@push('head')
    @include('hams.session', ['hamsRole' => auth()->user()->hamsRole()])
    <script defer src="{{ asset('hams/workflows.js') }}"></script>
    <script type="module" src="{{ asset('hams/navigation.js') }}"></script>
    <script defer src="{{ asset('hams/properties.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('hams/properties.css') }}">
@endpush
@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    <aside class="sidebar" id="navigation">
        <a href="{{ route('hams.workspace') }}" class="brand"><span class="monogram">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></a>
        <nav id="hams-navigation" aria-label="Main navigation"><div data-workflow="navigation"></div></nav>
    </aside>
    <button class="scrim" aria-label="Close menu" data-menu></button>
    <div class="workspace">
        <header class="top">
            <div class="top-left">
                <button type="button" class="icon-button sidebar-toggle" data-menu aria-label="Toggle navigation" aria-controls="navigation"><i class="fas fa-bars"></i></button>
                <a href="{{ route('hams.workspace') }}">{{ trans('general.hams_roles.'.auth()->user()->hamsRole()) }}</a> / @yield('crumbs')<span>@yield('title')</span>
            </div>
            <form action="{{ route('logout.post') }}" method="POST">@csrf<button class="button">{{ trans('hams/assets.sign_out') }}</button></form>
        </header>
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            <div class="page-head"><h1>@yield('title')</h1>@if ($property ?? null)<span>{{ $property->name }} &middot; {{ $property->property_code }}</span>@endif</div>
            @yield('page')
        </main>
    </div>
@stop
