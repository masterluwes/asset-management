@props(['user'])
{{-- A user's HAMS role name; the Snipe-IT superuser is the break-glass account, not a HAMS role. --}}
@if ($user->isSuperUser())
    {{ trans('hams.break_glass') }}
@elseif ($user->hamsRole())
    {{ trans('hams.roles.'.$user->hamsRole()) }}
@else
    {{ trans('hams.no_role') }}
@endif
