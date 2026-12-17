{{-- Asset pages and My profile: the HAMS shell with feedback and the page heading from @section('title'). --}}
@extends('hams.shell')
@section('shell')
    <main id="main" class="property-main">
        @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
        <div class="page-head"><h1>@yield('title')</h1>@if ($property ?? null)<span>{{ $property->name }} &middot; {{ $property->property_code }}</span>@endif</div>
        @yield('page')
    </main>
@stop
