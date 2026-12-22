{{--
    TI2-186: above the form, the first problem that has no place beside its own field. $beside lists the fields that
    show their own error (patterns like "_snipeit_*" allowed), so nothing shows twice and nothing is hidden.
--}}
@php($unplaced = collect($errors->getMessages())->reject(fn ($messages, $key) => \Illuminate\Support\Str::is($beside, $key))->flatten()->first())
@if ($unplaced)<p class="feedback error" role="alert">{{ $unplaced }}</p>@endif
