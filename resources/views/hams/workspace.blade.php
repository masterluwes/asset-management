{{-- Ejay's HAMS workspace (resources/views/hams/preview.html), served behind sign-in and locked to the user's role. --}}
@extends('layouts.hams')

@section('title', 'HAMS')

@push('head')
    @include('hams.session', ['hamsRole' => $role])
    <script>
        window.hamsSession.accessUrl = {{ Illuminate\Support\Js::from(auth()->user()->can('manage-property-access') ? route('hams.access.index') : null) }};
        window.hamsSession.usersUrl = {{ Illuminate\Support\Js::from(auth()->user()->hamsRole() === 'property' && auth()->user()->can('manage-property-users') ? route('hams.users.index') : null) }};
        window.hamsSession.historyUrl = {{ Illuminate\Support\Js::from(route('hams.history.index')) }};
    </script>
    {{-- The file time in the URL makes browsers fetch a script again after it changes. --}}
    @foreach (['navigation', 'inventory-data', 'sample-inventory', 'screens', 'workflows', 'workspace', 'user-links'] as $script)
        <script defer src="{{ url('hams/'.$script.'.js') }}?v={{ filemtime(public_path('hams/'.$script.'.js')) }}"></script>
    @endforeach
@endpush

@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    <template id="live-inventory">@include($role === 'system' ? 'hams.properties.overview' : (isset($dashboard) ? 'hams.dashboard' : 'hams.home'))</template>
    <div id="app"></div>
    <dialog id="dialog" aria-labelledby="dialog-title"></dialog>
    <div role="status" id="toast"></div>
    <noscript>{{ trans('general.hams_enable_javascript') }}</noscript>
@stop
