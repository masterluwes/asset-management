{{-- Ejay's HAMS workspace (public/hams/index.html), served behind sign-in and locked to the user's role. --}}
@extends('layouts.hams')

@section('title', 'HAMS')

@push('head')
    <script>
        window.hamsSession = {{ Illuminate\Support\Js::from([
            'role' => $role,
            'name' => auth()->user()->display_name ?: auth()->user()->getFullNameAttribute(),
            'logout' => route('logout.post'),
            'csrf' => csrf_token(),
            'accessUrl' => auth()->user()->can('manage-property-access') ? route('hams.access.index') : null,
        ]) }};
    </script>
    <script defer src="{{ url('hams/navigation.js') }}"></script>
    <script defer src="{{ url('hams/inventory-data.js') }}"></script>
    <script defer src="{{ url('hams/sample-inventory.js') }}"></script>
    <script defer src="{{ url('hams/screens.js') }}"></script>
    <script defer src="{{ url('hams/workflows.js') }}"></script>
    <script defer src="{{ url('hams/workspace.js') }}"></script>
@endpush

@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    <div id="app"></div>
    <dialog id="dialog" aria-labelledby="dialog-title"></dialog>
    <div role="status" id="toast"></div>
    <noscript>{{ trans('general.hams_enable_javascript') }}</noscript>
@stop
