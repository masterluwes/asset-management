@extends('hams.shell')
@section('title', trans('hams/locations.title'))
@section('shell')
        <main id="main" class="property-main">
            {{-- A change to one room is confirmed in its own row, where the page opens again. --}}
            @if (session('success') && ! session('changed_room'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @php
                $sentForm = is_string(old('_form')) ? old('_form') : '';
                $refused = fn (string $form) => $sentForm === $form && $errors->any();
                // The same people who have History in their menu.
                $seesHistory = auth()->user()->hasHamsAccess(['property', 'staff']);
            @endphp
            @include('hams.partials.top-error', ['beside' => match (true) {
                $sentForm === 'add-floor', str_starts_with($sentForm, 'floor-') => ['name', 'sort_order'],
                $sentForm === 'bulk' => ['rooms', 'bulk_type'],
                str_starts_with($sentForm, 'room-') => ['name', 'status', 'type', 'room_class_id'],
                default => [],
            }])
            <div class="page-head">
                <h1>{{ trans('hams/locations.title') }}</h1>
                @if ($canManage)
                    <div class="page-actions">
                        <a class="button" href="{{ route('hams.locations.classes.index') }}"><i class="fas fa-layer-group" aria-hidden="true"></i>{{ trans('hams/room-classes.link') }}</a>
                        <button type="button" class="button @if ($floors->isEmpty()) primary @endif" data-opens="add-floor"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/locations.add_floor') }}</button>
                        @if ($floors->isNotEmpty())
                            <a class="button" href="{{ route('hams.locations.rooms.range.create', ['floor' => $floor->id]) }}"><i class="fas fa-list-ol" aria-hidden="true"></i>{{ trans('hams/locations.add_range') }}</a>
                            <a class="button primary" href="{{ route('hams.locations.rooms.create', ['floor' => $floor->id]) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/locations.add_room') }}</a>
                        @endif
                    </div>
                @endif
            </div>
            <p class="location-intro">{{ $canManage ? trans('hams/locations.intro', ['property' => $property->name]) : trans('hams/locations.view_only') }}</p>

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
                    @if ($roomClasses->isNotEmpty())
                        <form method="get" action="{{ route('hams.locations.index') }}" class="go-to-room">
                            <input type="hidden" name="floor" value="{{ $floor->id }}">
                            <label>{{ trans('hams/locations.filter_type') }}
                                <select name="type" data-submit-on-change>
                                    <option value="">{{ trans('hams/locations.filter_all') }}</option>
                                    <option value="none" @selected($type === 'none')>{{ trans('hams/room-classes.no_class') }}</option>
                                    @foreach ($roomClasses as $classId => $choice)
                                        <option value="{{ $classId }}" @selected($type === (string) $classId)>{{ $choice->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <noscript><button class="button">{{ trans('hams/locations.filter_show') }}</button></noscript>
                        </form>
                    @endif
                    <nav aria-label="{{ trans('hams/locations.floors') }}">
                        <p>{{ trans('hams/locations.choose_floor') }}</p>
                        <ul>
                            @foreach ($floors as $choice)
                                <li><a class="button" href="{{ route('hams.locations.index', array_filter(['floor' => $choice->id, 'type' => $type])) }}#floor-{{ $choice->id }}" @if ($choice->id === $floor->id) aria-current="true" @endif>{{ $choice->name }} <small>{{ trans_choice('hams/locations.room_count', $roomCounts[$choice->id] ?? 0) }}</small></a></li>
                            @endforeach
                        </ul>
                    </nav>
                </section>
                <section class="panel" id="floor-{{ $floor->id }}">
                    <header class="panel-head">
                        <h2>{{ $floor->name }} <small>{{ trans_choice('hams/locations.room_count', $rooms->count()) }}</small></h2>
                        <div class="row-actions">
                            @if ($seesHistory)<a class="button small" href="{{ route('hams.history.index', ['floor' => $floor->id]) }}"><i class="fas fa-history" aria-hidden="true"></i>{{ trans('hams/locations.floor_history') }}</a>@endif
                            @if ($canManage)
                                <button type="button" class="button small" data-opens="edit-floor"><i class="fas fa-pen" aria-hidden="true"></i>{{ trans('hams/locations.edit_floor') }}</button>
                                @if ($floorIsEmpty && ! $floor->hams_used)
                                    <button type="button" class="button small danger" data-opens="remove-floor"><i class="fas fa-trash" aria-hidden="true"></i>{{ trans('hams/locations.remove_floor') }}</button>
                                @endif
                            @endif
                        </div>
                    </header>
                    @if ($rooms->isEmpty() && ! $floorIsEmpty)
                        <div class="empty"><strong>{{ trans('hams/locations.filter_empty') }}</strong><p>{{ trans('hams/locations.filter_empty_hint') }}</p></div>
                    @elseif ($rooms->isEmpty())
                        <div class="empty"><strong>{{ trans('hams/locations.no_rooms') }}</strong>@if ($canManage)<p>{{ trans('hams/locations.no_rooms_hint') }}</p>@endif</div>
                    @else
                        @php
                            $canSetTypes = $canManage && $roomClasses->isNotEmpty() && $rooms->contains('hams_room_type', 'guest_room');
                            $bulkSent = $sentForm === 'bulk';
                            $tickedRooms = $bulkSent ? array_map('strval', array_filter((array) old('rooms', []), 'is_scalar')) : [];
                        @endphp
                        @if ($canSetTypes)
                            <form method="post" action="{{ route('hams.locations.rooms.type') }}" id="bulk-type" class="bulk-type" aria-label="{{ trans('hams/locations.bulk_title') }}">
                                @csrf
                                <input type="hidden" name="_form" value="bulk">
                                <input type="hidden" name="floor_id" value="{{ $floor->id }}">
                                <label class="room-choice"><input type="checkbox" data-tick-all> <span>{{ trans('hams/locations.bulk_all') }}</span></label>
                                <label class="sr-only" for="bulk-type-choice">{{ trans('hams/locations.bulk_type') }}</label>
                                <select name="bulk_type" id="bulk-type-choice" required @if ($bulkSent && $errors->has('bulk_type')) aria-invalid="true" @endif>
                                    <option value="">{{ trans('hams/room-classes.choose') }}</option>
                                    @foreach ($roomClasses as $classId => $choice)
                                        <option value="{{ $classId }}" @selected($bulkSent && (string) (is_scalar(old('bulk_type')) ? old('bulk_type') : '') === (string) $classId)>{{ $choice->name }}</option>
                                    @endforeach
                                </select>
                                <button class="button">{{ trans('hams/locations.bulk_save') }}</button>
                                @if ($bulkSent && $errors->hasAny(['rooms', 'bulk_type']))<span class="error" role="alert">{{ $errors->first('rooms') ?: $errors->first('bulk_type') }}</span>@endif
                            </form>
                        @endif
                        <table class="sample-table wide-table">
                            <thead><tr>
                                <th>{{ trans('hams/locations.room_number') }}</th><th>{{ trans('hams/room-classes.room_class') }}</th>
                                <th>{{ trans('hams/locations.status') }}</th><th>{{ trans('hams/locations.assets') }}</th>
                                @if ($canManage || $seesHistory)<th class="actions-cell">{{ trans('hams/locations.actions') }}</th>@endif
                            </tr></thead>
                            <tbody>
                            @foreach ($rooms as $room)
                                <tr id="room-{{ $room->id }}">
                                    <td data-label="{{ trans('hams/locations.room_number') }}">
                                        @if (session('success') && session('changed_room') === $room->id)<p class="feedback" role="status">{{ session('success') }}</p>@endif
                                        @if ($canSetTypes && $room->hams_room_type === 'guest_room')
                                            <label class="room-tick"><input type="checkbox" name="rooms[]" value="{{ $room->id }}" form="bulk-type" aria-label="{{ trans('hams/locations.bulk_tick', ['number' => $room->hams_room_number]) }}" @checked(in_array((string) $room->id, $tickedRooms, true))> <strong>{{ $room->hams_room_number }}</strong></label>
                                        @else
                                            <strong>{{ $room->hams_room_number }}</strong>
                                        @endif
                                        @if ($room->name !== $room->hams_room_number)<small class="room-name">{{ $room->name }}</small>@endif
                                    </td>
                                    <td data-label="{{ trans('hams/room-classes.room_class') }}">
                                        @if ($room->hams_room_type === 'guest_room')
                                            @if ($choice = $roomClasses->get($room->hams_room_class_id)){{ $choice->name }}@else<span class="not-recorded">{{ trans('hams/room-classes.no_class') }}</span>@endif
                                            <small class="room-name">{{ trans('hams/locations.types.guest_room') }}</small>
                                        @else
                                            {{ trans('hams/locations.types.'.$room->hams_room_type) }}
                                        @endif
                                    </td>
                                    <td data-label="{{ trans('hams/locations.status') }}">
                                        <span class="inventory-condition" data-working="{{ $room->hams_out_of_service ? 'false' : 'true' }}">{{ trans('hams/locations.'.($room->hams_out_of_service ? 'out_of_service' : 'in_service')) }}</span>
                                    </td>
                                    <td data-label="{{ trans('hams/locations.assets') }}">
                                        @if ($assetCount = $assetCounts[$room->id] ?? 0)
                                            <a class="asset-count" href="{{ route($assetsRoute, ['room' => $room->id]) }}" aria-label="{{ trans_choice('hams/locations.assets_of_room', $assetCount, ['number' => $room->hams_room_number]) }}">{{ $assetCount }}</a>
                                        @else
                                            0
                                        @endif
                                        @if ($difference = $compared[$room->id] ?? null)
                                            <details class="type-difference">
                                                <summary>{{ collect(['missing', 'extra'])->filter(fn ($side) => $difference[$side])->map(fn ($side) => trans('hams/locations.'.$side.'_count', ['count' => array_sum($difference[$side])]))->implode(', ') }}<span class="sr-only"> {{ $room->hams_room_number }}</span></summary>
                                                @foreach (['missing', 'extra'] as $side)
                                                    @if ($difference[$side])<p>{{ trans('hams/locations.'.$side.'_list', ['list' => collect($difference[$side])->map(fn ($count, $assetType) => $count.' × '.$assetType)->implode(', ')]) }}</p>@endif
                                                @endforeach
                                            </details>
                                        @endif
                                    </td>
                                    @if ($canManage || $seesHistory)
                                        <td class="actions-cell"><div class="row-actions">
                                            @if ($seesHistory)<a class="button small" href="{{ route('hams.history.index', ['room' => $room->id]) }}"><i class="fas fa-history" aria-hidden="true"></i>{{ trans('hams/locations.history') }}<span class="sr-only"> {{ $room->hams_room_number }}</span></a>@endif
                                            @if ($canManage)
                                                <button type="button" class="button small" data-opens="edit-room-{{ $room->id }}"><i class="fas fa-pen" aria-hidden="true"></i>{{ trans('hams/locations.edit') }}<span class="sr-only"> {{ $room->hams_room_number }}</span></button>
                                                @unless ($room->hams_used)
                                                    <button type="button" class="button small danger" data-opens="remove-room-{{ $room->id }}"><i class="fas fa-trash" aria-hidden="true"></i>{{ trans('hams/locations.remove') }}<span class="sr-only"> {{ $room->hams_room_number }}</span></button>
                                                @endunless
                                            @endif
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

            @if ($canManage)
                @php($addFloorSent = $sentForm === 'add-floor')
                <x-hams-dialog id="add-floor" :title="trans('hams/locations.add_floor')" :open="$refused('add-floor')">
                    <form method="post" action="{{ route('hams.locations.floors.store') }}" class="property-fields">
                        @csrf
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
                        <x-hams-dialog-buttons :label="trans('hams/locations.add_floor')" />
                    </form>
                </x-hams-dialog>

                @if ($floors->isNotEmpty())
                    @php($floorSent = $sentForm === 'floor-'.$floor->id)
                    <x-hams-dialog id="edit-floor" :title="trans('hams/locations.edit_floor')" :open="$refused('floor-'.$floor->id)">
                        <form method="post" action="{{ route('hams.locations.floors.update', $floor->id) }}" class="property-fields">
                            @csrf @method('PATCH')
                            <input type="hidden" name="_form" value="floor-{{ $floor->id }}">
                            <label>{{ trans('hams/locations.floor_name') }}<input name="name" required maxlength="50" value="{{ $floorSent && is_string(old('name')) ? old('name') : $floor->name }}" @if ($floorSent && $errors->has('name')) aria-invalid="true" @endif>
                                @if ($floorSent && $errors->has('name'))<span class="error">{{ $errors->first('name') }}</span>@endif</label>
                            <label>{{ trans('hams/locations.display_order') }}<input name="sort_order" type="number" min="0" max="999" required value="{{ $floorSent && is_string(old('sort_order')) ? old('sort_order') : $floor->hams_sort_order }}" @if ($floorSent && $errors->has('sort_order')) aria-invalid="true" @endif>
                                <small>{{ trans('hams/locations.display_order_hint') }}</small>
                                @if ($floorSent && $errors->has('sort_order'))<span class="error">{{ $errors->first('sort_order') }}</span>@endif</label>
                            <x-hams-dialog-buttons :label="trans('hams/locations.save')" />
                        </form>
                    </x-hams-dialog>
                    @if ($floorIsEmpty && ! $floor->hams_used)
                        <x-hams-dialog id="remove-floor" :title="trans('hams/locations.remove_floor')">
                            <form method="post" action="{{ route('hams.locations.floors.destroy', $floor->id) }}" class="property-fields">
                                @csrf @method('DELETE')
                                <p>{{ trans('hams/locations.remove_floor_confirm', ['name' => $floor->name]) }}</p>
                                <x-hams-dialog-buttons :label="trans('hams/locations.remove_floor')" danger />
                            </form>
                        </x-hams-dialog>
                    @endif
                @endif

                @foreach ($rooms as $room)
                    @php($roomSent = $refused('room-'.$room->id))
                    <x-hams-dialog id="edit-room-{{ $room->id }}" :title="trans('hams/locations.edit_room', ['number' => $room->hams_room_number])" :open="$roomSent">
                        <form method="post" action="{{ route('hams.locations.rooms.update', $room->id) }}" class="property-fields">
                            @csrf @method('PATCH')
                            <input type="hidden" name="_form" value="room-{{ $room->id }}">
                            <input type="hidden" name="floor_id" value="{{ $floor->id }}">
                            @include('hams.locations.type-select', ['sent' => $roomSent, 'current' => $room->hams_room_type])
                            <label>{{ trans('hams/locations.room_name') }}<input name="name" maxlength="100" value="{{ $roomSent && is_string(old('name')) ? old('name') : ($room->name === $room->hams_room_number ? '' : $room->name) }}" @if ($roomSent && $errors->has('name')) aria-invalid="true" @endif>
                                <small>{{ trans('hams/locations.room_name_hint') }}</small>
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
                            <x-hams-dialog-buttons :label="trans('hams/locations.save')" />
                        </form>
                    </x-hams-dialog>
                    @unless ($room->hams_used)
                        <x-hams-dialog id="remove-room-{{ $room->id }}" :title="trans('hams/locations.remove_room', ['number' => $room->hams_room_number])">
                            <form method="post" action="{{ route('hams.locations.rooms.destroy', $room->id) }}" class="property-fields">
                                @csrf @method('DELETE')
                                <p>{{ trans('hams/locations.remove_room_confirm', ['number' => $room->hams_room_number]) }}</p>
                                <x-hams-dialog-buttons :label="trans('hams/locations.remove')" danger />
                            </form>
                        </x-hams-dialog>
                    @endunless
                @endforeach
            @endif
        </main>
@stop
