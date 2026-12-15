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
            'usersUrl' => auth()->user()->hamsRole() === 'property' ? route('hams.users.index') : null,
        ]) }};
    </script>
    {{-- The file time in the URL makes browsers fetch a script again after it changes. --}}
    @foreach (['navigation', 'inventory-data', 'sample-inventory', 'screens', 'workflows', 'workspace', 'user-links'] as $script)
        <script defer src="{{ url('hams/'.$script.'.js') }}?v={{ filemtime(public_path('hams/'.$script.'.js')) }}"></script>
    @endforeach
@endpush

@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    <div id="app"></div>
    <dialog id="dialog" aria-labelledby="dialog-title"></dialog>
    <div role="status" id="toast"></div>
    <noscript>{{ trans('general.hams_enable_javascript') }}</noscript>
@stop
