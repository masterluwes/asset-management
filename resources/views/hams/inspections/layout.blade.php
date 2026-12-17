@extends('hams.shell')
@section('title', trans('hams/inspections.title'))
@push('head')
    <link rel="stylesheet" href="{{ asset('hams/inspections.css') }}">
@endpush
@section('shell')
    <main id="main" class="property-main inspection-main">
        @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
        @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
        @yield('inspection')
    </main>
@stop
