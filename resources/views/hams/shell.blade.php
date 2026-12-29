{{--
    One shell for every server-rendered HAMS page: sidebar with the property card and menu, then a top bar with the
    breadcrumb and account menu. Pages put their <main> in @section('shell'); @section('title') names the page and
    @section('crumbs') can add links between the role and the title.
--}}
@extends('layouts.hams')
@php($shellRole = auth()->user()->hamsRole())
@push('head')
    @if ($shellRole)
        @include('hams.session', ['hamsRole' => $shellRole])
        <script defer src="{{ asset('hams/workflows.js') }}"></script>
        <script type="module" src="{{ asset('hams/navigation.js') }}?v={{ filemtime(public_path('hams/navigation.js')) }}"></script>
    @endif
    <script defer src="{{ asset('hams/properties.js') }}?v={{ filemtime(public_path('hams/properties.js')) }}"></script>
    <link rel="stylesheet" href="{{ asset('hams/properties.css') }}">
    <link rel="stylesheet" href="{{ asset('hams/forms.css') }}?v={{ filemtime(public_path('hams/forms.css')) }}"><script defer src="{{ asset('hams/forms.js') }}?v={{ filemtime(public_path('hams/forms.js')) }}" data-saving="{{ trans('hams.form_saving') }}" data-offline="{{ trans('hams.form_offline') }}" data-show-password="{{ trans('hams.form_show_password') }}" data-hide-password="{{ trans('hams.form_hide_password') }}" data-one-problem="{{ trans('hams.form_one_problem') }}" data-many-problems="{{ trans('hams.form_many_problems') }}" data-error-fields="{{ implode(' ', $errors->keys()) }}" data-old-fields="{{ implode(' ', array_keys(session()->getOldInput())) }}"></script>
@endpush
@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    @if ($shellRole)
        <aside class="sidebar" id="navigation">
            <a href="{{ route('hams.workspace') }}" class="brand"><span class="monogram">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></a>
            @include('hams.partials.property-card')
            <nav id="hams-navigation" aria-label="Main navigation"><div data-workflow="navigation"></div></nav>
        </aside>
        <button class="scrim" aria-label="Close menu" data-menu></button>
    @endif
    {{-- The break-glass superuser has no HAMS role, so the page opens without the HAMS menu. --}}
    <div class="workspace{{ $shellRole ? '' : ' no-rail' }}">
        <header class="top">
            <div class="top-left">
                @if ($shellRole)
                    <button type="button" class="icon-button sidebar-toggle" data-menu aria-label="{{ trans('general.toggle_navigation') }}" aria-controls="navigation"><i class="fas fa-bars"></i></button>
                @endif
                <nav class="crumb" aria-label="Breadcrumb">
                    <a href="{{ $shellRole ? route('hams.workspace') : route('home') }}">{{ $shellRole ? trans('general.hams_roles.'.$shellRole) : trans('general.dashboard') }}</a>
                    <b aria-hidden="true">/</b> @yield('crumbs')<span aria-current="page">@yield('title')</span>
                </nav>
            </div>
            <div class="top-right">
                @if ($shellRole)
                    <button type="button" class="search-trigger" aria-keyshortcuts="Control+K"><i aria-hidden="true" class="fas fa-search"></i><span>{{ trans($shellRole !== 'system' && request()->attributes->get('hamsManaged') ? 'hams.find_anything' : 'hams.find_page') }}</span><kbd>Ctrl K</kbd></button>
                @endif
                @if (in_array($shellRole, ['property', 'staff', 'maintenance'], true))
                    @php($newAlerts = \App\Helpers\HamsAlerts::unread(auth()->user()))
                    <a class="icon-button bell" href="{{ route('hams.alerts') }}" aria-label="{{ $newAlerts ? trans('hams/alerts.new_count', ['count' => $newAlerts]) : trans('hams/alerts.title') }}"><i class="fas fa-bell" aria-hidden="true"></i>@if ($newAlerts)<b aria-hidden="true">{{ $newAlerts > 99 ? '99+' : $newAlerts }}</b>@endif</a>
                @endif
                @include('hams.partials.account-menu')
            </div>
        </header>
        <p class="offline-note" role="status" data-offline="@yield('offline', trans('hams.offline'))" data-online="{{ trans('hams.online') }}"></p>
        @yield('shell')
    </div>
    @if ($shellRole)
        <dialog id="dialog" aria-labelledby="dialog-title"></dialog>
    @endif
    <x-hams-dialog id="unsaved" :title="trans('hams.unsaved_title')">
        <div class="property-fields">
            <p>{{ trans('hams.unsaved_text') }}</p>
            <div class="dialog-actions">
                <button type="button" class="button danger" data-discard>{{ trans('hams.unsaved_discard') }}</button>
                <button type="button" class="button primary" data-close autofocus>{{ trans('hams.unsaved_stay') }}</button>
            </div>
        </div>
    </x-hams-dialog>
@stop
