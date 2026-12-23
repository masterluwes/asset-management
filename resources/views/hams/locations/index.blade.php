@extends('hams.shell')
@section('title', trans('hams/locations.title'))
@section('shell')
        <main id="main" class="property-main">
            {{-- A change to one room is confirmed in its own row, where the page opens again. --}}
            @if (session('success') && ! session('changed_room'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @php($sentForm = is_string(old('_form')) ? old('_form') : '')
            @include('hams.partials.top-error', ['beside' => ['number', 'from', 'to', ...match (true) {
                $sentForm === 'add-floor', str_starts_with($sentForm, 'floor-') => ['name', 'sort_order'],
                $sentForm === 'add-room' => ['name', 'room_class_id'],
                $sentForm === 'range' => ['room_class_id'],
                str_starts_with($sentForm, 'room-') => ['name', 'status', 'room_class_id'],
                default => [],
            }]])
            <div class="page-head"><h1>{{ trans('hams/locations.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
            <p class="location-intro">{{ $canManage ? trans('hams/locations.intro', ['property' => $property->name]) : trans('hams/locations.view_only') }}@if ($canManage) <a href="{{ route('hams.locations.classes.index') }}">{{ trans('hams/room-classes.link') }}</a>@endif</p>

            <div class="directory-grid">
                <div>
                    @if ($floors->isNotEmpty())
                        <section class="panel floor-picker">
                            <form method="get" action="{{ route('hams.locations.index') }}" class="go-to-room" role="search">
                                <input type="hidden" name="floor" value="{{ $floor->id }}">
                                <label>{{ trans('hams/locations.go_to_room') }}
                                    <input name="go" maxlength="20" autocomplete="off" value="{{ $goTo }}" @if ($goTo !== '') aria-invalid="true" @endif>
                                    <small>{{ trans('hams/locations.go_to_room_hint') }}</small>
                                    @if ($goTo !== '')<span class="error">{{ trans('hams/locations.room_not_found', ['number' => $goTo]) }}</span>@endif
                                </label>
                                <button class="button">{{ trans('hams/locations.go') }}</button>
                            </form>
                            <nav aria-label="{{ trans('hams/locations.floors') }}">
                                <p>{{ trans('hams/locations.choose_floor') }}</p>
                                <ul>
                                    @foreach ($floors as $choice)
                                        <li><a class="button" href="{{ route('hams.locations.index', ['floor' => $choice->id]) }}#floor-{{ $choice->id }}" @if ($choice->id === $floor->id) aria-current="true" @endif>{{ $choice->name }} <small>{{ trans_choice('hams/locations.room_count', $roomCounts[$choice->id] ?? 0) }}</small></a></li>
                                    @endforeach
                                </ul>
                            </nav>
                        </section>
                        <section class="panel" id="floor-{{ $floor->id }}">
                            <header class="panel-head">
                                <h2>{{ $floor->name }}</h2>
                                <small>{{ trans('hams/locations.floor') }} &middot; {{ trans('hams/locations.display_order') }} {{ $floor->hams_sort_order }} &middot; {{ trans_choice('hams/locations.room_count', $rooms->count()) }}</small>
                            </header>
                            @if ($canManage)
                                <div class="location-actions">
                                    @php($floorSent = $sentForm === 'floor-'.$floor->id)
                                    <details @if ($floorSent && $errors->any()) open @endif>
                                        <summary>{{ trans('hams/locations.edit') }}</summary>
                                        <form method="post" action="{{ route('hams.locations.floors.update', $floor->id) }}" class="inline-fields">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="_form" value="floor-{{ $floor->id }}">
                                            <label>{{ trans('hams/locations.floor_name') }}<input name="name" required maxlength="50" value="{{ $floorSent && is_string(old('name')) ? old('name') : $floor->name }}" @if ($floorSent && $errors->has('name')) aria-invalid="true" @endif>
                                                @if ($floorSent && $errors->has('name'))<span class="error">{{ $errors->first('name') }}</span>@endif</label>
                                            <label>{{ trans('hams/locations.display_order') }}<input name="sort_order" type="number" min="0" max="999" required value="{{ $floorSent && is_string(old('sort_order')) ? old('sort_order') : $floor->hams_sort_order }}" @if ($floorSent && $errors->has('sort_order')) aria-invalid="true" @endif>
                                                @if ($floorSent && $errors->has('sort_order'))<span class="error">{{ $errors->first('sort_order') }}</span>@endif</label>
                                            <button class="button primary">{{ trans('hams/locations.save') }}</button>
                                        </form>
                                    </details>
                                    @if ($rooms->isEmpty() && ! $floor->hams_used)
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
                            @if ($rooms->isEmpty())
                                <p class="pad">{{ trans('hams/locations.no_rooms') }}</p>
                            @else
                                <table class="sample-table">
                                    <thead><tr>
                                        <th>{{ trans('hams/locations.room_number') }}</th><th>{{ trans('hams/locations.room_type') }}</th>
                                        <th>{{ trans('hams/locations.status') }}</th><th>{{ trans('hams/locations.assets') }}</th>
                                        @if ($canManage)<th><span class="sr-only">{{ trans('hams/locations.edit') }}</span></th>@endif
                                    </tr></thead>
                                    <tbody>
                                    @foreach ($rooms as $room)
                                        @php($roomSent = $sentForm === 'room-'.$room->id && $errors->any())
                                        <tr id="room-{{ $room->id }}">
                                            <td data-label="{{ trans('hams/locations.room_number') }}">
                                                @if (session('success') && session('changed_room') === $room->id)<p class="feedback" role="status">{{ session('success') }}</p>@endif
                                                <strong>{{ $room->hams_room_number }}</strong>
                                                @if ($room->name !== $room->hams_room_number)<small class="room-name">{{ $room->name }}</small>@endif
                                                <small><a href="{{ route('hams.history.index', ['room' => $room->id]) }}">{{ trans('hams.history.full_history') }}</a></small>
                                            </td>
                                            <td data-label="{{ trans('hams/locations.room_type') }}">{{ trans('hams/locations.types.'.$room->hams_room_type) }}@if ($room->hams_room_class_id && isset($roomClasses[$room->hams_room_class_id]))<small class="room-name">{{ $roomClasses[$room->hams_room_class_id] }}</small>@endif</td>
                                            <td data-label="{{ trans('hams/locations.status') }}">
                                                <span class="inventory-condition" data-working="{{ $room->hams_out_of_service ? 'false' : 'true' }}">{{ trans('hams/locations.'.($room->hams_out_of_service ? 'out_of_service' : 'in_service')) }}</span>
                                            </td>
                                            <td data-label="{{ trans('hams/locations.assets') }}">
                                                @if ($assetCount = $assetCounts[$room->id] ?? 0)
                                                    <a class="asset-count" href="{{ route($assetsRoute, ['room' => $room->id]) }}" aria-label="{{ trans_choice('hams/locations.assets_of_room', $assetCount, ['number' => $room->hams_room_number]) }}">{{ $assetCount }}</a>
                                                @else
                                                    0
                                                @endif
                                            </td>
                                            @if ($canManage)
                                                <td class="location-actions-cell"><div class="location-actions">
                                                    <details @if ($roomSent) open @endif>
                                                        <summary>{{ trans('hams/locations.edit') }}</summary>
                                                        <form method="post" action="{{ route('hams.locations.rooms.update', $room->id) }}" class="inline-fields">
                                                            @csrf @method('PATCH')
                                                            <input type="hidden" name="_form" value="room-{{ $room->id }}">
                                                            <input type="hidden" name="floor_id" value="{{ $floor->id }}">
                                                            <label>{{ trans('hams/locations.room_name') }}<input name="name" maxlength="100" value="{{ $roomSent && is_string(old('name')) ? old('name') : ($room->name === $room->hams_room_number ? '' : $room->name) }}" @if ($roomSent && $errors->has('name')) aria-invalid="true" @endif>
                                                                @if ($roomSent && $errors->has('name'))<span class="error">{{ $errors->first('name') }}</span>@endif</label>
                                                            <label>{{ trans('hams/locations.status') }}
                                                                <select name="status">
                                                                    <option value="in_service">{{ trans('hams/locations.in_service') }}</option>
                                                                    <option value="out_of_service" @selected($roomSent ? old('status') === 'out_of_service' : $room->hams_out_of_service)>{{ trans('hams/locations.out_of_service') }}</option>
                                                                </select>
                                                                <small>{{ trans('hams/locations.out_of_service_hint') }}</small>
                                                                @if ($roomSent && $errors->has('status'))<span class="error">{{ $errors->first('status') }}</span>@endif
                                                            </label>
                                                            @include('hams.locations.class-select', ['current' => $room->hams_room_class_id, 'sent' => $roomSent])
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
                                                </div></td>
                                            @endif
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </section>
                    @else
                        <section class="panel"><div class="empty"><strong>{{ trans('hams/locations.no_floors') }}</strong>@if ($canManage)<p>{{ trans('hams/locations.no_floors_hint') }}</p>@endif</div></section>
                    @endif
                </div>

                <div>
                    @if ($preview)
                        <section class="panel" id="range-preview">
                            <header class="panel-head"><h2>{{ trans('hams/locations.preview_title', ['from' => $preview['from'], 'to' => $preview['to'], 'floor' => $preview['floor']->name]) }}</h2></header>
                            <div class="property-fields">
                                <p><strong>{{ trans('hams/locations.will_create', ['count' => count($preview['new'])]) }}</strong> &middot; {{ trans('hams/locations.types.'.$preview['type']) }}@if ($preview['room_class_id']) &middot; {{ $roomClasses[$preview['room_class_id']] ?? '' }}@endif</p>
                                @if ($preview['new'])<p class="room-list">{{ implode(', ', $preview['new']) }}</p>@endif
                                @if ($preview['skipped'])
                                    <p><strong>{{ trans('hams/locations.will_skip') }}</strong></p>
                                    <p class="room-list">{{ implode(', ', $preview['skipped']) }}</p>
                                @endif
                                <form method="post" action="{{ route('hams.locations.rooms.range') }}" class="inline-fields">
                                    @csrf
                                    @foreach (['floor_id' => $preview['floor']->id, 'from' => $preview['from'], 'to' => $preview['to'], 'type' => $preview['type'], 'room_class_id' => $preview['room_class_id'], 'confirm' => 1] as $name => $value)
                                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                    @endforeach
                                    <button class="button primary" @disabled(! $preview['new'])>{{ trans('hams/locations.confirm_range', ['count' => count($preview['new'])]) }}</button>
                                    <a class="button" href="{{ route('hams.locations.index', ['floor' => $floor->id]) }}">{{ trans('hams/locations.cancel') }}</a>
                                </form>
                            </div>
                        </section>
                    @endif

                    @if ($canManage)
                        <section class="panel">
                            <header class="panel-head"><h2>{{ trans('hams/locations.add_floor') }}</h2></header>
                            <form method="post" action="{{ route('hams.locations.floors.store') }}" class="property-fields">
                                @csrf
                                @php($addFloorSent = $sentForm === 'add-floor')
                                <input type="hidden" name="_form" value="add-floor">
                                <label>{{ trans('hams/locations.floor_name') }}
                                    <input name="name" required maxlength="50" value="{{ $addFloorSent && is_string(old('name')) ? old('name') : '' }}" @if ($addFloorSent && $errors->has('name')) aria-invalid="true" @endif>
                                    <small>{{ trans('hams/locations.floor_name_hint') }}</small>
                                    @if ($addFloorSent && $errors->has('name'))<span class="error">{{ $errors->first('name') }}</span>@endif
                                </label>
                                <label>{{ trans('hams/locations.display_order') }}
                                    <input name="sort_order" type="number" min="0" max="999" required value="{{ $addFloorSent && is_string(old('sort_order')) ? old('sort_order') : ($floors->max('hams_sort_order') ?? -1) + 1 }}" @if ($addFloorSent && $errors->has('sort_order')) aria-invalid="true" @endif>
                                    <small>{{ trans('hams/locations.display_order_hint') }}</small>
                                    @if ($addFloorSent && $errors->has('sort_order'))<span class="error">{{ $errors->first('sort_order') }}</span>@endif
                                </label>
                                <button class="button primary">{{ trans('hams/locations.add_floor') }}</button>
                            </form>
                        </section>

                        @if ($floors->isNotEmpty())
                            <section class="panel">
                                <header class="panel-head"><h2>{{ trans('hams/locations.add_room') }}</h2></header>
                                <form method="post" action="{{ route('hams.locations.rooms.store') }}" class="property-fields">
                                    @csrf
                                    <input type="hidden" name="_form" value="add-room">
                                    @include('hams.locations.floor-select')
                                    <label>{{ trans('hams/locations.room_number') }}<input name="number" required maxlength="20" value="{{ (is_string(old('number')) ? old('number') : '') }}" @error('number') aria-invalid="true" @enderror>
                                        @error('number')<span class="error">{{ $message }}</span>@enderror
                                    </label>
                                    <label>{{ trans('hams/locations.room_name') }}<input name="name" maxlength="100" value="{{ $sentForm === 'add-room' && is_string(old('name')) ? old('name') : '' }}" @if ($sentForm === 'add-room' && $errors->has('name')) aria-invalid="true" @endif><small>{{ trans('hams/locations.room_name_hint') }}</small>
                                        @if ($sentForm === 'add-room' && $errors->has('name'))<span class="error">{{ $errors->first('name') }}</span>@endif</label>
                                    @include('hams.locations.type-select')
                                    @include('hams.locations.class-select', ['current' => null, 'sent' => $sentForm === 'add-room'])
                                    <button class="button primary">{{ trans('hams/locations.add_room') }}</button>
                                </form>
                            </section>

                            <section class="panel">
                                <header class="panel-head"><h2>{{ trans('hams/locations.add_range') }}</h2></header>
                                <form method="post" action="{{ route('hams.locations.rooms.range') }}" class="property-fields">
                                    @csrf
                                    <input type="hidden" name="_form" value="range">
                                    @include('hams.locations.floor-select')
                                    <div class="formgrid">
                                        <label>{{ trans('hams/locations.from') }}<input name="from" type="number" min="1" max="99999" required value="{{ (is_string(old('from')) ? old('from') : $preview['from'] ?? '') }}" @error('from') aria-invalid="true" @enderror>
                                            @error('from')<span class="error">{{ $message }}</span>@enderror</label>
                                        <label>{{ trans('hams/locations.to') }}<input name="to" type="number" min="1" max="99999" required value="{{ (is_string(old('to')) ? old('to') : $preview['to'] ?? '') }}" @error('to') aria-invalid="true" @enderror>
                                            @error('to')<span class="error">{{ $message }}</span>@enderror</label>
                                    </div>
                                    @include('hams.locations.type-select')
                                    @include('hams.locations.class-select', ['current' => null, 'sent' => $sentForm === 'range'])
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
                                <small>{{ $event->actor_name }} &middot; {{ $event->role }} &middot; {{ \App\Helpers\HamsTime::dateTime($event->created_at) }}</small>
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
@stop
