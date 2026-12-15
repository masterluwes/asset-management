@extends('layouts.hams')
@section('title', trans('hams/inspections.title'))
@push('head')
    @include('hams.session', ['hamsRole' => auth()->user()->hamsRole()])
    <script defer src="{{ asset('hams/workflows.js') }}"></script>
    <script type="module" src="{{ asset('hams/navigation.js') }}"></script>
    <script defer src="{{ asset('hams/properties.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('hams/properties.css') }}">
    <link rel="stylesheet" href="{{ asset('hams/inspections.css') }}">
@endpush
@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    <aside class="sidebar" id="navigation">
        <a href="{{ route('hams.workspace') }}" class="brand"><span class="monogram">H</span><div><strong>HAMS</strong><small>{{ trans('hams/inspections.app_tagline') }}</small></div></a>
        <nav id="hams-navigation" aria-label="{{ trans('hams/inspections.main_navigation') }}"><div data-workflow="navigation"></div></nav>
    </aside>
    <button class="scrim" aria-label="{{ trans('hams/inspections.close_menu') }}" data-menu></button>
    <div class="workspace">
        <header class="top">
            <div class="top-left">
                <button type="button" class="icon-button sidebar-toggle" data-menu aria-label="{{ trans('general.toggle_navigation') }}" aria-controls="navigation"><i class="fas fa-bars"></i></button>
                <a href="{{ route('hams.workspace') }}">{{ trans('general.hams_roles.'.auth()->user()->hamsRole()) }}</a> / <span>{{ trans('hams/inspections.title') }}</span>
            </div>
            <form action="{{ route('logout.post') }}" method="POST">@csrf<button class="button">{{ trans('hams/assets.sign_out') }}</button></form>
        </header>
        <main id="main" class="property-main inspection-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            @yield('inspection')
        </main>
    </div>
@stop
