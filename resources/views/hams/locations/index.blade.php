@extends('layouts.hams')
@section('title', trans('hams/locations.title'))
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
                <a href="{{ route('hams.workspace') }}">{{ trans('general.hams_roles.'.auth()->user()->hamsRole()) }}</a> / <span>{{ trans('hams/locations.title') }}</span>
            </div>
            <form action="{{ route('logout.post') }}" method="POST">@csrf<button class="button">{{ trans('hams/locations.sign_out') }}</button></form>
        </header>
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            <div class="page-head"><h1>{{ trans('hams/locations.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
            <p class="location-intro">{{ $canManage ? trans('hams/locations.intro', ['property' => $property->name]) : trans('hams/locations.view_only') }}</p>

            <div class="directory-grid">
                <div>
                    @forelse ($floors as $floor)
                        @php($floorRooms = $rooms->get($floor->id, collect()))
                        <section class="panel" id="floor-{{ $floor->id }}">
                            <header class="panel-head">
                                <h2>{{ $floor->name }}</h2>
                                <small>{{ trans('hams/locations.floor') }} &middot; {{ trans('hams/locations.display_order') }} {{ $floor->hams_sort_order }} &middot; {{ trans_choice('hams/locations.room_count', $floorRooms->count()) }}</small>
                            </header>
                            @if ($canManage)
                                <div class="location-actions">
                                    <details>
                                        <summary>{{ trans('hams/locations.edit') }}</summary>
                                        <form method="post" action="{{ route('hams.locations.floors.update', $floor->id) }}" class="inline-fields">
                                            @csrf @method('PATCH')
                                            <label>{{ trans('hams/locations.floor_name') }}<input name="name" required maxlength="50" value="{{ $floor->name }}"></label>
                                            <label>{{ trans('hams/locations.display_order') }}<input name="sort_order" type="number" min="0" max="999" required value="{{ $floor->hams_sort_order }}"></label>
                                            <button class="button primary">{{ trans('hams/locations.save') }}</button>
                                        </form>
                                    </details>
                                    @if ($floorRooms->isEmpty() && ! $floor->hams_used)
                                        <details>
                                            <summary>{{ trans('hams/locations.remove') }}</summary>
                                            <form method="post" action="{{ route('hams.locations.floors.destroy', $floor->id) }}" class="inline-fields">
                                                @csrf @method('DELETE')
                                                <p>{{ trans('hams/locations.remove_floor_confirm', ['name' => $floor->name]) }}</p>
                                                <button class="button danger">{{ trans('hams/locations.remove') }}</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            @endif
                            @if ($floorRooms->isEmpty())
                                <p class="pad">{{ trans('hams/locations.no_rooms') }}</p>
                            @else
                                <table class="sample-table">
                                    <thead><tr>
                                        <th>{{ trans('hams/locations.room_number') }}</th><th>{{ trans('hams/locations.room_type') }}</th>
                                        <th>{{ trans('hams/locations.status') }}</th><th>{{ trans('hams/locations.assets') }}</th>
                                        @if ($canManage)<th><span class="sr-only">{{ trans('hams/locations.edit') }}</span></th>@endif
                                    </tr></thead>
                                    <tbody>
                                    @foreach ($floorRooms as $room)
                                        <tr>
                                            <td data-label="{{ trans('hams/locations.room_number') }}">
                                                <strong>{{ $room->hams_room_number }}</strong>
                                                @if ($room->name !== $room->hams_room_number)<small class="room-name">{{ $room->name }}</small>@endif
                                                <small><a href="{{ route('hams.history.index', ['room' => $room->id]) }}">{{ trans('hams.history.full_history') }}</a></small>
                                            </td>
                                            <td data-label="{{ trans('hams/locations.room_type') }}">{{ trans('hams/locations.types.'.$room->hams_room_type) }}</td>
                                            <td data-label="{{ trans('hams/locations.status') }}">
                                                <span class="inventory-condition" data-working="{{ $room->hams_out_of_service ? 'false' : 'true' }}">{{ trans('hams/locations.'.($room->hams_out_of_service ? 'out_of_service' : 'in_service')) }}</span>
                                            </td>
                                            <td data-label="{{ trans('hams/locations.assets') }}">{{ $assetCounts[$room->id] ?? 0 }}</td>
                                            @if ($canManage)
                                                <td class="location-actions">
                                                    <details>
                                                        <summary>{{ trans('hams/locations.edit') }}</summary>
                                                        <form method="post" action="{{ route('hams.locations.rooms.update', $room->id) }}" class="inline-fields">
                                                            @csrf @method('PATCH')
                                                            <label>{{ trans('hams/locations.room_name') }}<input name="name" maxlength="100" value="{{ $room->name === $room->hams_room_number ? '' : $room->name }}"></label>
                                                            <label>{{ trans('hams/locations.status') }}
                                                                <select name="status">
                                                                    <option value="in_service">{{ trans('hams/locations.in_service') }}</option>
                                                                    <option value="out_of_service" @selected($room->hams_out_of_service)>{{ trans('hams/locations.out_of_service') }}</option>
                                                                </select>
                                                                <small>{{ trans('hams/locations.out_of_service_hint') }}</small>
                                                            </label>
                                                            <button class="button primary">{{ trans('hams/locations.save') }}</button>
                                                        </form>
                                                    </details>
                                                    @unless ($room->hams_used)
                                                        <details>
                                                            <summary>{{ trans('hams/locations.remove') }}</summary>
                                                            <form method="post" action="{{ route('hams.locations.rooms.destroy', $room->id) }}" class="inline-fields">
                                                                @csrf @method('DELETE')
                                                                <p>{{ trans('hams/locations.remove_room_confirm', ['number' => $room->hams_room_number]) }}</p>
                                                                <button class="button danger">{{ trans('hams/locations.remove') }}</button>
                                                            </form>
                                                        </details>
                                                    @endunless
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </section>
                    @empty
                        <section class="panel"><div class="empty"><strong>{{ trans('hams/locations.no_floors') }}</strong>@if ($canManage)<p>{{ trans('hams/locations.no_floors_hint') }}</p>@endif</div></section>
                    @endforelse
                </div>

                <div>
                    @if ($preview)
                        <section class="panel" id="range-preview">
                            <header class="panel-head"><h2>{{ trans('hams/locations.preview_title', ['from' => $preview['from'], 'to' => $preview['to'], 'floor' => $preview['floor']->name]) }}</h2></header>
                            <div class="property-fields">
                                <p><strong>{{ trans('hams/locations.will_create', ['count' => count($preview['new'])]) }}</strong> &middot; {{ trans('hams/locations.types.'.$preview['type']) }}</p>
                                @if ($preview['new'])<p class="room-list">{{ implode(', ', $preview['new']) }}</p>@endif
                                @if ($preview['skipped'])
                                    <p><strong>{{ trans('hams/locations.will_skip') }}</strong></p>
                                    <p class="room-list">{{ implode(', ', $preview['skipped']) }}</p>
                                @endif
                                <form method="post" action="{{ route('hams.locations.rooms.range') }}" class="inline-fields">
                                    @csrf
                                    @foreach (['floor_id' => $preview['floor']->id, 'from' => $preview['from'], 'to' => $preview['to'], 'type' => $preview['type'], 'confirm' => 1] as $name => $value)
                                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                    @endforeach
                                    <button class="button primary" @disabled(! $preview['new'])>{{ trans('hams/locations.confirm_range', ['count' => count($preview['new'])]) }}</button>
                                    <a class="button" href="{{ route('hams.locations.index') }}">{{ trans('hams/locations.cancel') }}</a>
                                </form>
                            </div>
                        </section>
                    @endif

                    @if ($canManage)
                        <section class="panel">
                            <header class="panel-head"><h2>{{ trans('hams/locations.add_floor') }}</h2></header>
                            <form method="post" action="{{ route('hams.locations.floors.store') }}" class="property-fields">
                                @csrf
                                <label>{{ trans('hams/locations.floor_name') }}
                                    <input name="name" required maxlength="50" value="{{ old('sort_order') ? (is_string(old('name')) ? old('name') : '') : '' }}">
                                    <small>{{ trans('hams/locations.floor_name_hint') }}</small>
                                </label>
                                <label>{{ trans('hams/locations.display_order') }}
                                    <input name="sort_order" type="number" min="0" max="999" required value="{{ (is_string(old('sort_order')) ? old('sort_order') : ($floors->max('hams_sort_order') ?? -1) + 1) }}">
                                    <small>{{ trans('hams/locations.display_order_hint') }}</small>
                                </label>
                                <button class="button primary">{{ trans('hams/locations.add_floor') }}</button>
                            </form>
                        </section>

                        @if ($floors->isNotEmpty())
                            <section class="panel">
                                <header class="panel-head"><h2>{{ trans('hams/locations.add_room') }}</h2></header>
                                <form method="post" action="{{ route('hams.locations.rooms.store') }}" class="property-fields">
                                    @csrf
                                    @include('hams.locations.floor-select')
                                    <label>{{ trans('hams/locations.room_number') }}<input name="number" required maxlength="20" value="{{ (is_string(old('number')) ? old('number') : '') }}" @error('number') aria-invalid="true" @enderror>
                                        @error('number')<span class="error">{{ $message }}</span>@enderror
                                    </label>
                                    <label>{{ trans('hams/locations.room_name') }}<input name="name" maxlength="100" value="{{ old('number') ? (is_string(old('name')) ? old('name') : '') : '' }}"><small>{{ trans('hams/locations.room_name_hint') }}</small></label>
                                    @include('hams.locations.type-select')
                                    <button class="button primary">{{ trans('hams/locations.add_room') }}</button>
                                </form>
                            </section>

                            <section class="panel">
                                <header class="panel-head"><h2>{{ trans('hams/locations.add_range') }}</h2></header>
                                <form method="post" action="{{ route('hams.locations.rooms.range') }}" class="property-fields">
                                    @csrf
                                    @include('hams.locations.floor-select')
                                    <div class="formgrid">
                                        <label>{{ trans('hams/locations.from') }}<input name="from" type="number" min="0" max="99999" required value="{{ (is_string(old('from')) ? old('from') : $preview['from'] ?? '') }}"></label>
                                        <label>{{ trans('hams/locations.to') }}<input name="to" type="number" min="0" max="99999" required value="{{ (is_string(old('to')) ? old('to') : $preview['to'] ?? '') }}"></label>
                                    </div>
                                    @include('hams.locations.type-select')
                                    <button class="button">{{ trans('hams/locations.preview') }}</button>
                                </form>
                            </section>
                        @endif
                    @endif

                    <section class="panel">
                        <header class="panel-head"><h2>{{ trans('hams/locations.history') }}</h2></header>
                        @forelse ($history as $event)
                            <article class="event">
                                <strong>{{ $event->action }}</strong>
                                <small>{{ $event->actor_name }} &middot; {{ $event->role }} &middot; {{ $event->created_at }}</small>
                                @foreach (['Before' => $event->old_value, 'After' => $event->new_value] as $label => $value)
                                    @if ($value)
                                        <p>{{ $label }} &middot; {{ collect(json_decode($value, true))->map(fn ($v, $k) => str_replace('_', ' ', $k).': '.(is_bool($v) ? ($v ? 'yes' : 'no') : ($v ?? '—')))->implode(', ') }}</p>
                                    @endif
                                @endforeach
                            </article>
                        @empty
                            <p class="pad">{{ trans('hams/locations.no_history') }}</p>
                        @endforelse
                    </section>
                </div>
            </div>
        </main>
    </div>
@stop
