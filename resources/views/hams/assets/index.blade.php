@extends('layouts.hams')
@section('title', trans('hams/assets.title'))
@push('head')
    @include('hams.session', ['hamsRole' => auth()->user()->hamsRole()])
    <script defer src="{{ asset('hams/workflows.js') }}"></script>
    <script type="module" src="{{ asset('hams/navigation.js') }}"></script>
    <script defer src="{{ asset('hams/properties.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('hams/properties.css') }}">
@endpush
@section('content')
    <a class="skip" href="#main">{{ trans('general.skip_to_main_content') }}</a>
    <aside class="sidebar" id="navigation">
        <a href="{{ route('hams.workspace') }}" class="brand"><span class="monogram">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></a>
        <nav id="hams-navigation" aria-label="Main navigation"><div data-workflow="navigation"></div></nav>
    </aside>
    <button class="scrim" aria-label="Close menu" data-menu></button>
    <div class="workspace">
        <header class="top">
            <div class="top-left">
                <button type="button" class="icon-button sidebar-toggle" data-menu aria-label="Toggle navigation" aria-controls="navigation"><i class="fas fa-bars"></i></button>
                <a href="{{ route('hams.workspace') }}">{{ trans('general.hams_roles.'.auth()->user()->hamsRole()) }}</a> / <span>{{ trans('hams/assets.title') }}</span>
            </div>
            <form action="{{ route('logout.post') }}" method="POST">@csrf<button class="button">{{ trans('hams/assets.sign_out') }}</button></form>
        </header>
        <main id="main" class="property-main">
            <div class="page-head"><h1>{{ trans('hams/assets.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
            <p class="location-intro">{{ trans('hams/assets.intro', ['property' => $property->name]) }}</p>

            <section class="panel">
                <button type="button" class="button filter-toggle" aria-expanded="false" aria-controls="asset-filters">
                    <i class="fas fa-filter" aria-hidden="true"></i> {{ trans('hams/assets.filters') }}
                    @if ($active = count(array_filter($filters)))<span class="filter-count">{{ $active }}</span>@endif
                </button>
                <form method="get" action="{{ route('hams.assets.index') }}" id="asset-filters" class="asset-filters">
                    <label class="asset-search">{{ trans('hams/assets.search') }}
                        <input type="search" name="q" maxlength="100" value="{{ $filters['q'] }}" autocomplete="off" aria-describedby="asset-search-hint">
                        <small id="asset-search-hint">{{ trans('hams/assets.search_hint') }}</small>
                    </label>
                    <label>{{ trans('hams/assets.floor') }}
                        <select name="floor" data-floor-picker>
                            <option value="">{{ trans('hams/assets.any_floor') }}</option>
                            @foreach ($floors as $floor)
                                <option value="{{ $floor->id }}" @selected($filters['floor'] === (int) $floor->id)>{{ $floor->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.room') }}
                        <select name="room" data-room-picker>
                            <option value="">{{ trans('hams/assets.any_room') }}</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id }}" data-floor="{{ $room->parent_id }}" @selected($filters['room'] === (int) $room->id)>{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ' · '.$room->name : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.type') }}
                        <select name="type">
                            <option value="">{{ trans('hams/assets.any_type') }}</option>
                            @foreach ($types as $type)
                                <option value="{{ $type->id }}" @selected($filters['type'] === (int) $type->id)>{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.status') }}
                        <select name="status">
                            <option value="">{{ trans('hams/assets.any_status') }}</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->id }}" @selected($filters['status'] === (int) $status->id)>{{ $status->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="filter-actions">
                        <button class="button primary">{{ trans('hams/assets.apply') }}</button>
                        <a class="button" href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.clear') }}</a>
                    </div>
                </form>
            </section>

            <section class="panel">
                <header class="panel-head"><h2 role="status">{{ trans_choice('hams/assets.count', $assets->total(), ['count' => number_format($assets->total())]) }}</h2></header>
                @if ($assets->isEmpty())
                    <div class="empty">
                        <strong>{{ trans('hams/assets.none') }}</strong>
                        <p>{{ trans('hams/assets.none_hint') }}</p>
                        <a class="button" href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.clear') }}</a>
                    </div>
                @else
                    <table class="sample-table asset-table">
                        <thead><tr>
                            <th>{{ trans('hams/assets.tag') }}</th><th>{{ trans('hams/assets.asset') }}</th><th>{{ trans('hams/assets.type') }}</th>
                            <th>{{ trans('hams/assets.location') }}</th><th>{{ trans('hams/assets.status') }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($assets as $asset)
                            <tr>
                                <td data-label="{{ trans('hams/assets.tag') }}">
                                    {{ $asset->asset_tag }}
                                    @if ($asset->serial)<small class="room-name">{{ trans('hams/assets.serial') }} {{ $asset->serial }}</small>@endif
                                    @if ($asset->hams_old_label)<small class="room-name">{{ trans('hams/assets.old_label') }} {{ $asset->hams_old_label }}</small>@endif
                                </td>
                                <td data-label="{{ trans('hams/assets.asset') }}">{{ $asset->name ?: $asset->model }}</td>
                                <td data-label="{{ trans('hams/assets.type') }}">{{ $asset->type }}</td>
                                <td data-label="{{ trans('hams/assets.location') }}">
                                    @if ($asset->room)
                                        {{ $asset->floor }} &middot; {{ $asset->room }}
                                        @if ($asset->room_name !== $asset->room)<small class="room-name">{{ $asset->room_name }}</small>@endif
                                    @else
                                        <span class="room-name">{{ trans('hams/assets.not_placed') }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ trans('hams/assets.status') }}">
                                    <span class="inventory-condition" data-working="{{ $asset->retired ? 'false' : 'true' }}">{{ $asset->status }}</span>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @include('hams.properties.pager', ['items' => $assets])
                @endif
            </section>
        </main>
    </div>
@stop
