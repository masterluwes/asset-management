@extends('hams.shell')
@section('title', 'Properties')
@section('shell')
    <main id="main" class="property-main">
        @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
        @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
        @yield('directory')
    </main>
@stop
