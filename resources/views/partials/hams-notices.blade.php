{{-- Flash messages and validation errors for the HAMS sign-in pages (the same keys x-notifications shows). --}}
@foreach (array_filter([session('error'), session('warning')]) as $message)
    <p class="notice error" role="alert">{{ $message }}</p>
@endforeach
@foreach ((array) session('error_messages') as $message)
    <p class="notice error" role="alert">{{ $message }}</p>
@endforeach
@foreach ($errors->all() as $message)
    <p class="notice error" role="alert">{{ $message }}</p>
@endforeach
@foreach (array_filter([session('status'), session('success'), session('info')]) as $message)
    <p class="notice" role="status">{{ $message }}</p>
@endforeach
