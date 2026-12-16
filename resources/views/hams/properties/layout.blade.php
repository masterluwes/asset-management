@extends('layouts.hams')
@section('title', 'Properties')
@push('head')
    @include('hams.session', ['hamsRole' => 'system'])
    <script defer src="{{ asset('hams/workflows.js') }}"></script>
    <script type="module" src="{{ asset('hams/navigation.js') }}"></script>
    <script defer src="{{ asset('hams/properties.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('hams/properties.css') }}">
@endpush
@section('content')
    <a class="skip" href="#main">Skip to content</a>
    <aside class="sidebar" id="navigation">
        <a href="{{ route('hams.workspace') }}" class="brand"><span class="monogram">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></a>
        <nav id="hams-navigation" aria-label="Main navigation"><div data-workflow="navigation"></div></nav>
    </aside>
    <button class="scrim" aria-label="Close menu" data-menu></button>
    <div class="workspace">
        <header class="top">
            <div class="top-left">
                <button type="button" class="icon-button sidebar-toggle" data-menu aria-label="Toggle navigation" aria-controls="navigation"><i class="fas fa-bars"></i></button>
                <a href="{{ route('hams.workspace') }}">Super Admin</a> / <a href="{{ route('hams.properties.index') }}">Properties</a>
            </div>
            <form action="{{ route('logout.post') }}" method="POST">@csrf<button class="button">Sign out</button></form>
        </header>
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            @yield('directory')
        </main>
    </div>
@stop
