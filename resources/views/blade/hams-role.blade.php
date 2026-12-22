@props(['user'])
{{-- A user's HAMS role name, with any extra work on top (TI2-178); the Snipe-IT superuser is the break-glass account, not a HAMS role. --}}
@if ($user->isSuperUser())
    {{ trans('hams.break_glass') }}
@elseif ($user->hamsExtraWork())
    {{ trans('hams.role_with_extra', ['role' => trans('hams.roles.'.$user->hamsRole()), 'extra' => trans('hams.extra_work_options.'.$user->hamsExtraWork())]) }}
@elseif ($user->hamsRole())
    {{ trans('hams.roles.'.$user->hamsRole()) }}
@else
    {{ trans('hams.no_role') }}
@endif
