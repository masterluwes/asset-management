{{-- Ejay's HAMS workspace (public/hams/index.html), served behind sign-in and locked to the user's role. --}}
@extends('layouts.hams')

@section('title', 'HAMS')

@push('head')
    @include('hams.session', ['hamsRole' => $role])
    <script defer src="{{ url('hams/navigation.js') }}"></script>
    <script defer src="{{ url('hams/inventory-data.js') }}"></script>
    <script defer src="{{ url('hams/sample-inventory.js') }}"></script>
    <script defer src="{{ url('hams/screens.js') }}"></script>
    <script defer src="{{ url('hams/workflows.js') }}"></script>
    <script defer src="{{ url('hams/workspace.js') }}"></script>
@endpush

@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    <template id="live-inventory">@include($role === 'system' ? 'hams.properties.overview' : 'hams.home')</template>
    <div id="app"></div>
    <dialog id="dialog" aria-labelledby="dialog-title"></dialog>
    <div role="status" id="toast"></div>
    <noscript>{{ trans('general.hams_enable_javascript') }}</noscript>
@stop
