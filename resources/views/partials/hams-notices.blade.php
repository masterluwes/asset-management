{{-- Flash messages and validation errors for the HAMS sign-in pages (the same keys x-notifications shows). --}}
@foreach (array_filter([session('error'), session('warning')]) as $message)
    <p class="notice error" role="alert">{{ $message }}</p>
@endforeach
@foreach ((array) session('error_messages') as $message)
    <p class="notice error" role="alert">{{ $message }}</p>
@endforeach
{{-- Invite rows (TI2-175) show their problems next to the person, and the summary above names who was not invited.
     A person's role or department form (sent with "for") shows its problems next to its own field. --}}
@foreach (collect($errors->getMessages())->reject(fn ($messages, $field) => str_starts_with($field, 'people.')
    || (old('for') !== null && in_array($field, ['reason', 'role', 'department_id'], true)))->flatten() as $message)
    <p class="notice error" role="alert">{{ $message }}</p>
@endforeach
@foreach (array_filter([session('status'), session('success'), session('info')]) as $message)
    <p class="notice" role="status">{{ $message }}</p>
@endforeach
