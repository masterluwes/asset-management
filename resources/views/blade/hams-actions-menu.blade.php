@props(['user'])
{{-- Everything that can be done for one person, behind one button (TI2-190). A native popover: it opens with the keyboard,
     closes with Esc and is not cut off by the table. The page puts in only the actions available for that person. --}}
<button type="button" class="button actions-button" popovertarget="actions-{{ $user->id }}" aria-label="{{ trans('hams.actions_for', ['name' => $user->full_name]) }}">
    {{ trans('hams.actions') }} <i class="fas fa-chevron-down" aria-hidden="true"></i>
</button>
<div popover id="actions-{{ $user->id }}" class="actions-menu">
    <strong>{{ $user->full_name }}</strong>
    {{ $slot }}
</div>
@pushOnce('head')<script defer src="{{ asset('hams/actions-menu.js') }}"></script>@endPushOnce
