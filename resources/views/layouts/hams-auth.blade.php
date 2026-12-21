{{-- Shell for the pages around sign-in (password reset, two-factor), matching auth/login.blade.php. --}}
@extends('layouts.hams')

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    @include('hams.partials.form-basics')
@endpush

@section('content')
<main id="main" class="auth" tabindex="-1">
    <div>
        <div class="brand"><span class="monogram" aria-hidden="true">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></div>

        <section class="panel pad">
            @yield('panel')
        </section>
    </div>
</main>
@stop
