@extends('hams.shell')
@section('title', trans('hams/rooms.list'))
@section('crumbs')<a href="{{ route('hams.locations.index') }}">{{ trans('hams/locations.title') }}</a> / @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}"><script defer src="{{ asset('hams/rooms.js') }}?v={{ filemtime(public_path('hams/rooms.js')) }}"></script>@endpush
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @include('hams.partials.top-error', ['beside' => ['own_name', 'own_area', 'own_department', 'own_code']])
            <div class="page-head">
                <h1>{{ trans('hams/rooms.list') }}</h1>
                <div class="page-actions">
                    <a class="button" href="{{ route('hams.locations.classes.index') }}"><i class="fas fa-layer-group" aria-hidden="true"></i>{{ trans('hams/room-classes.link') }}</a>
                    <button type="button" class="button primary" data-opens="own-asset"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/rooms.own_add') }}</button>
                </div>
            </div>
            <p class="location-intro">{{ trans('hams/rooms.list_intro', ['property' => $property->name]) }}</p>
            @if ($without = $areas->collapse()->reject(fn ($type) => isset($looksAfter[$type->id]))->count())
                <p class="feedback warning">{{ trans_choice('hams/rooms.list_without', $without, ['count' => $without]) }}</p>
            @endif
            <form method="post" action="{{ route('hams.locations.asset-list.update') }}" class="panel type-list">
                @csrf @method('PATCH')
                @foreach ($areas as $area => $types)
                    <h2 class="room-area">{{ $area === '' ? trans('hams/rooms.own_no_area') : trans('hams/room-classes.areas.'.$area) }}</h2>
                    <ul>
                        @foreach ($types as $type)
                            <li>
                                <span><strong>{{ $type->name }}</strong>@if ($type->hams_company_id) <b class="own-badge">{{ trans('hams/rooms.own') }}</b>@endif</span>
                                <span class="type-code">{{ $type->hams_code }}</span>
                                <select name="departments[{{ $type->id }}]" aria-label="{{ trans('hams/rooms.list_department') }}: {{ $type->name }}">
                                    <option value="">{{ trans('hams/rooms.list_choose') }}</option>
                                    @foreach ($departments as $department)<option value="{{ $department->id }}" @selected(($looksAfter[$type->id]->id ?? null) === $department->id)>{{ $department->name }}</option>@endforeach
                                </select>
                                @if ($type->hams_company_id)<button type="button" class="button small" data-opens="remove-own-{{ $type->id }}">{{ trans('hams/rooms.own_remove') }}<span class="sr-only"> {{ $type->name }}</span></button>@else<span class="type-spacer"></span>@endif
                            </li>
                        @endforeach
                    </ul>
                @endforeach
                <div class="save-bar"><small></small><button class="button primary">{{ trans('hams/rooms.list_save') }}</button></div>
            </form>
            @foreach ($areas->collapse()->whereNotNull('hams_company_id') as $type)
                <x-hams-dialog id="remove-own-{{ $type->id }}" :title="trans('hams/rooms.own_remove').' '.$type->name">
                    <form method="post" action="{{ route('hams.locations.asset-list.destroy', $type->id) }}" class="property-fields">@csrf @method('DELETE')
                        <p>{{ trans('hams/rooms.own_remove_confirm', ['name' => $type->name]) }}</p>
                        <x-hams-dialog-buttons :label="trans('hams/rooms.own_remove')" danger />
                    </form>
                </x-hams-dialog>
            @endforeach
            @include('hams.locations.own-asset', ['typeNames' => $areas->collapse()->pluck('name')])
        </main>
@stop
