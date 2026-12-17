{{-- Shell for HAMS pages (sign-in and /workspace), styled by Ejay's public/hams/workspace.css. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title') · HAMS</title>
    <link rel="stylesheet" href="{{ url('css/build/fontawesome.css') }}">
    <link rel="stylesheet" href="{{ url('hams/workspace.css') }}">
    @stack('head')
    {{-- Last, so every HAMS page and role shares one look. --}}
    <link rel="stylesheet" href="{{ url('hams/theme.css') }}?v={{ filemtime(public_path('hams/theme.css')) }}">
</head>
<body>
    @yield('content')
</body>
</html>
