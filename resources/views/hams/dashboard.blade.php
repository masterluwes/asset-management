{{-- The dashboard of a Property Admin, Staff or Maintenance Personnel account; the figures come from BuildPropertyDashboardAction. --}}
@extends('hams.assets.layout')
@php
    $user = auth()->user();
    $canInspect = $user->hamsCan('inspect_rooms');
    $canManage = $user->hamsCan('manage_assets');
    $isPropertyAdmin = $user->hamsRole() === 'property';
    $repairs = $user->hasHamsAccess(['maintenance']);
    $checks = $user->hasHamsAccess(['staff']);
    // Property Admins have the registry; everyone else has the same list of the assets placed in rooms.
    $list = fn (string $state) => route($isPropertyAdmin ? 'hams.assets.index' : 'hams.assets.rooms', ['state' => $state]);
    $showDue = $isPropertyAdmin || $canInspect;
    $floorName = fn ($name) => ctype_digit((string) $name) ? trans('hams/assets.floor_label', ['floor' => $name]) : $name;
    $inRepair = $dashboard['repair']->count() + $dashboard['fixed']->count();
    $oldest = fn ($assets) => $assets->pluck('since')->filter()->min();
    $rows = \App\Actions\Hams\BuildPropertyDashboardAction::LIST_SIZE;
    $unchecked = $canManage ? \App\Http\Controllers\HamsFoundAssetController::unchecked((int) request()->attributes->get('hamsCompanyIds')[0])->count() : 0;
    $new = $activity->where('isNew', true)->count();
@endphp
@section('title', trans('hams/dashboard.title'))
@section('subtitle', trans('hams/dashboard.intro', ['date' => \App\Helpers\HamsTime::local(now())->format('l, F j'), 'property' => $dashboard['property']->name]))
@push('head')
    <link rel="stylesheet" href="{{ asset('hams/registry.css') }}?v={{ filemtime(public_path('hams/registry.css')) }}">
    <link rel="stylesheet" href="{{ asset('hams/dashboard.css') }}?v={{ filemtime(public_path('hams/dashboard.css')) }}">
    <script defer src="{{ asset('hams/asset-list.js') }}?v={{ filemtime(public_path('hams/asset-list.js')) }}"></script>
@endpush
@section('actions')
    @if ($canManage)
        <a class="button primary" href="{{ route('hams.assets.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/dashboard.register_asset') }}</a>
    @elseif ($canInspect)
        <a class="button" href="{{ route('hams.inspections.index') }}"><i class="fas fa-clipboard-check" aria-hidden="true"></i>{{ trans('hams/dashboard.inspect_room') }}</a>
    @endif
@endsection
@section('page')
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    <div class="property-dashboard">
    @include('hams.partials.setup-steps', ['step' => null])
    @if ($unchecked)
        <p class="feedback warning added-notice">{{ trans_choice('hams/assets.added_waiting', $unchecked, ['count' => $unchecked]) }} <a href="{{ route('hams.assets.added') }}">{{ trans('hams/assets.added_check') }}</a></p>
    @endif

    <ul class="day-tiles">
        <li><a href="{{ $list('send') }}"><b @class(['bad' => $dashboard['send']->isNotEmpty()])>{{ number_format($dashboard['send']->count()) }}</b>
            <span><strong>{{ trans('hams/repairs.states.send') }}</strong><small>{{ ($at = $oldest($dashboard['send'])) ? trans('hams/dashboard.oldest_waiting', ['days' => lcfirst(\App\Helpers\HamsRepairs::days($at))]) : trans('hams/dashboard.none_waiting') }}</small></span></a></li>
        <li><a href="{{ $list('missing') }}"><b @class(['bad' => $dashboard['missing']->isNotEmpty()])>{{ number_format($dashboard['missing']->count()) }}</b>
            <span><strong>{{ trans('hams/dashboard.missing') }}</strong><small>{{ trans($dashboard['missing']->isEmpty() ? 'hams/dashboard.all_found' : ($canManage ? 'hams/dashboard.missing_hint' : 'hams/dashboard.missing_look')) }}</small></span></a></li>
        @if ($showDue)
            <li><a @if ($canInspect) href="{{ route('hams.inspections.index') }}" @endif><b @class(['warn' => $dashboard['overdueCount'] > 0])>{{ number_format($dashboard['overdueCount']) }}</b>
                <span><strong>{{ trans('hams/dashboard.rooms_overdue') }}</strong><small>{{ $dashboard['neverCount'] ? trans('hams/dashboard.more_never', ['count' => number_format($dashboard['neverCount'])]) : trans('hams/dashboard.none_never') }}</small></span></a></li>
        @endif
        <li><a href="{{ $list('repair') }}"><b>{{ number_format($inRepair) }}</b>
            <span><strong>{{ trans('hams/dashboard.in_repair') }}</strong><small>{{ $dashboard['fixed']->isNotEmpty() ? trans('hams/dashboard.fixed_count', ['count' => $dashboard['fixed']->count()]) : (($at = $oldest($dashboard['repair'])) ? trans('hams/dashboard.oldest_since', ['date' => \App\Helpers\HamsTime::date($at)]) : trans('hams/dashboard.nothing_in_repair')) }}</small></span></a></li>
        @unless ($showDue)
            <li><a href="{{ route('hams.locations.index') }}"><b>{{ number_format($dashboard['roomCount']) }}</b><span><strong>{{ trans('hams/dashboard.rooms') }}</strong><small>{{ trans('hams/dashboard.rooms_hint') }}</small></span></a></li>
        @endunless
    </ul>

    <nav class="asset-tabs" aria-label="{{ trans('hams/dashboard.title') }}">
        @foreach ($tabs as $name)
            <a href="{{ route('hams.workspace', $name === 'action' ? [] : ['show' => $name]) }}" @if ($tab === $name) aria-current="page" @endif>{{ trans('hams/dashboard.tabs.'.$name) }}@if ($name === 'activity' && $new && $tab !== 'activity')<span class="filter-count">{{ $new }}<span class="sr-only"> {{ trans('hams/dashboard.new') }}</span></span>@endif</a>
        @endforeach
    </nav>

    @if ($tab === 'rooms')
        @include('hams.dashboard.rooms')
    @elseif ($tab === 'activity')
        @include('hams.dashboard.activity')
    @else
        <div class="day-columns">
            <div class="day-main">
                @if ($checks && $dashboard['fixed']->isNotEmpty())@include('hams.dashboard.fixed')@endif
                @if ($canInspect && ! $isPropertyAdmin)
                    @if ($room = $dashboard['dueRooms']->first())
                        <section class="panel day-next">
                            <p><strong>{{ trans('hams/inspections.next_room', ['room' => $room->hams_room_number]) }}</strong> {{ $room->last_inspected_at ? ($room->days_overdue ? trans_choice('hams/inspections.days_overdue', $room->days_overdue, ['count' => $room->days_overdue]) : trans('hams/inspections.due_today')) : trans('hams/inspections.never_inspected') }}.</p>
                            <form method="POST" action="{{ route('hams.inspections.open', $room->id) }}" data-busy="{{ trans('hams.form_wait') }}">@csrf<button class="button primary">{{ trans('hams/inspections.inspect_room', ['room' => $room->hams_room_number]) }}</button></form>
                        </section>
                    @endif
                    @include('hams.dashboard.due', ['mine' => $dashboard['myFloors']->isNotEmpty()])
                @endif
                @if ($repairs)@include('hams.dashboard.repairs')@endif
                @if ($isPropertyAdmin)@include('hams.dashboard.assets', ['state' => 'send', 'title' => trans('hams/repairs.states.send'), 'none' => trans('hams/dashboard.none_waiting')])@endif
            </div>
            <div class="day-side">
                @unless ($isPropertyAdmin || $repairs)@include('hams.dashboard.assets', ['state' => 'send', 'title' => trans('hams/repairs.states.send'), 'none' => trans('hams/dashboard.none_waiting')])@endunless
                @include('hams.dashboard.assets', ['state' => 'missing', 'title' => trans('hams/dashboard.missing'), 'none' => trans('hams/dashboard.all_found')])
                @if ($showDue && ($isPropertyAdmin || ! $canInspect))@include('hams.dashboard.due', ['mine' => false])@endif
            </div>
        </div>
    @endif
    </div>
@stop
