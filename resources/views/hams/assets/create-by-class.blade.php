@extends('hams.assets.layout')
@section('title', trans('hams/room-classes.check_title'))
@section('subtitle', trans('hams/room-classes.check_intro'))
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}"><script defer src="{{ asset('hams/asset-form.js') }}?v={{ filemtime(public_path('hams/asset-form.js')) }}"></script>@endpush
@section('crumbs')<a href="{{ session('hams.asset_list', route('hams.assets.index')) }}">{{ trans('hams/assets.title') }}</a> / @endsection
@php
    // Without an earlier try, every room is ticked except one where an asset was retired or moved out.
    $sent = is_array(old('rooms')) ? array_map('strval', array_filter(old('rooms'), 'is_scalar')) : null;
    $isTicked = fn ($room) => $sent === null ? ! $room->touched : in_array((string) $room->id, $sent, true);
    $value = fn (string $field) => is_string(old($field)) ? old($field) : '';
    $ticked = $rooms->filter($isTicked);
    $total = $ticked->sum('count');
    // Assets per department in one room, for the totals beside the list.
    $perDepartment = fn ($room) => $room->adds->groupBy(fn ($add) => $departmentOf[$add->type_id]->name ?? '')->map(fn ($adds) => $adds->sum(fn ($add) => count($add->models)));
@endphp
@section('actions')
    @if ($rooms->isNotEmpty())
        <button class="button primary" form="fill-rooms" data-fill-button data-one="{{ trans_choice('hams/room-classes.fill_button', 1) }}" data-many="{{ trans_choice('hams/room-classes.fill_button', 2, ['count' => ':count']) }}" data-none="{{ trans('hams/room-classes.fill_none_ticked') }}">{{ $total ? trans_choice('hams/room-classes.fill_button', $total, ['count' => number_format($total)]) : trans('hams/room-classes.fill_none_ticked') }}</button>
    @endif
@endsection
@section('page')
    @include('hams.partials.setup-steps', ['step' => 'register'])
    @include('hams.partials.top-error', ['beside' => ['departments', 'departments.*', 'purchase_date', 'supplier', 'order_number']])
    @if ($rooms->isEmpty())
        <section class="panel"><div class="empty">
            @if ($counts->classes === 0)
                <strong>{{ trans('hams/room-classes.no_classes') }}</strong><p>{{ trans('hams/room-classes.no_classes_hint') }}</p>
                @if (auth()->user()->hamsCan('manage_rooms'))<p><a class="button primary" href="{{ route('hams.locations.classes.index') }}">{{ trans('hams/room-classes.title') }}</a></p>@endif
            @elseif ($counts->rooms === $counts->untyped)
                <strong>{{ trans('hams/room-classes.no_typed_rooms') }}</strong><p>{{ trans('hams/room-classes.no_typed_rooms_hint') }}</p>
                <p><a class="button primary" href="{{ route('hams.locations.index') }}">{{ trans('hams/locations.title') }}</a></p>
            @else
                <strong>{{ trans('hams/room-classes.all_filled') }}</strong><p>{{ trans('hams/room-classes.all_filled_hint') }}</p>
                <p><a class="button primary" href="{{ route('hams.assets.labels') }}">{{ trans('hams/labels.title') }}</a></p>
            @endif
        </div></section>
    @else
        <form method="post" action="{{ route('hams.assets.store-by-class') }}" id="fill-rooms" class="type-editor" data-fill-rooms data-labels-url="{{ route('hams.assets.labels') }}">
            @csrf
            <div class="fill-main">
                <section class="panel">
                    <table class="fill-types" data-rooms-one="{{ trans_choice('hams/room-classes.room_count', 1) }}" data-rooms-many="{{ trans_choice('hams/room-classes.room_count', 2, ['count' => ':count']) }}" data-assets-one="{{ trans_choice('hams/room-classes.asset_count', 1) }}" data-assets-many="{{ trans_choice('hams/room-classes.asset_count', 2, ['count' => ':count']) }}">
                        <thead class="sr-only"><tr><th scope="col">{{ trans('hams/room-classes.room_class') }}</th><th scope="col">{{ trans('hams/dashboard.rooms') }}</th><th scope="col">{{ trans('hams/assets.title') }}</th></tr></thead>
                        <tbody>
                            @foreach ($rooms->groupBy('class') as $name => $classRooms)
                                @php($classTicked = $classRooms->filter($isTicked))
                                <tr data-class-row="{{ $name }}">
                                    <th scope="row">{{ $name }}<small>{{ $classRooms->pluck('count')->unique()->count() === 1 ? trans('hams/room-classes.each_room', ['assets' => trans_choice('hams/room-classes.asset_count', $classRooms->first()->count, ['count' => $classRooms->first()->count])]) : trans('hams/room-classes.each_differs') }}</small></th>
                                    <td data-class-rooms>{{ trans_choice('hams/room-classes.room_count', $classTicked->count(), ['count' => $classTicked->count()]) }}</td>
                                    <td data-class-assets>{{ trans_choice('hams/room-classes.asset_count', $classTicked->sum('count'), ['count' => number_format($classTicked->sum('count'))]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/room-classes.which_rooms') }}</h2></header>
                    <p class="pad">{{ trans('hams/room-classes.which_rooms_hint') }}@if ($rooms->contains('touched', true)) {{ trans('hams/room-classes.touched_hint') }}@endif</p>
                    @foreach ($rooms->groupBy('floor_id') as $floorRooms)
                        <details class="fill-floor" data-fill-floor @if ($loop->first || $floorRooms->contains(fn ($room) => $room->touched)) open @endif>
                            <summary><span>{{ ctype_digit((string) $floorRooms->first()->floor) ? trans('hams/assets.floor_label', ['floor' => $floorRooms->first()->floor]) : $floorRooms->first()->floor }}</span>
                                <small data-floor-count data-label="{{ trans('hams/room-classes.floor_ticked') }}">{{ trans('hams/room-classes.floor_ticked', ['ticked' => $floorRooms->filter($isTicked)->count(), 'count' => $floorRooms->count()]) }}</small></summary>
                            <label class="room-choice fill-all" hidden><input type="checkbox" data-tick-floor> <strong>{{ trans('hams/assets.whole_floor') }}</strong></label>
                            <div class="room-grid">
                                @foreach ($floorRooms as $room)
                                    <label class="room-choice"><input type="checkbox" name="rooms[]" value="{{ $room->id }}" @checked($isTicked($room)) data-class="{{ $room->class }}" data-count="{{ $room->count }}" data-departments="{{ $perDepartment($room)->toJson() }}">
                                        <span>{{ $room->hams_room_number }} <small>{{ $room->class }}, {{ $room->count }}</small>@if ($room->touched)<small class="fill-touched">{{ trans('hams/room-classes.touched') }}</small>@endif</span></label>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </section>
                <details class="panel fill-details" @if ($errors->hasAny(['purchase_date', 'supplier', 'order_number']) || $value('purchase_date') || $value('supplier') || $value('order_number')) open @endif>
                    <summary>{{ trans('hams/room-classes.fill_purchase') }}</summary>
                    <div class="property-fields">
                        <p>{{ trans('hams/room-classes.fill_purchase_hint') }}</p>
                        <div class="formgrid">
                            <label>{{ trans('hams/assets.purchase_date') }}
                                <input type="date" name="purchase_date" max="{{ \App\Helpers\HamsTime::today() }}" value="{{ $value('purchase_date') }}" @error('purchase_date') aria-invalid="true" @enderror>
                                @error('purchase_date')<span class="error">{{ $message }}</span>@enderror
                            </label>
                            <label>{{ trans('hams/assets.order_number') }}
                                <input name="order_number" maxlength="191" autocomplete="off" value="{{ $value('order_number') }}" @error('order_number') aria-invalid="true" @enderror>
                                @error('order_number')<span class="error">{{ $message }}</span>@enderror
                            </label>
                            <label>{{ trans('hams/assets.supplier') }}
                                <input name="supplier" maxlength="255" list="hams-suppliers" autocomplete="off" value="{{ $value('supplier') }}" @error('supplier') aria-invalid="true" @enderror>
                                <datalist id="hams-suppliers">@foreach ($suppliers as $supplier)<option value="{{ $supplier }}">@endforeach</datalist>
                                @error('supplier')<span class="error">{{ $message }}</span>@enderror
                            </label>
                        </div>
                    </div>
                </details>
            </div>
            <aside>
                <section class="panel type-total">
                    <p><strong data-fill-total>{{ number_format($total) }}</strong><span data-fill-rooms-total data-one="{{ trans('hams/room-classes.assets_in_rooms_one') }}" data-many="{{ trans('hams/room-classes.assets_in_rooms') }}">{{ trans($ticked->count() === 1 ? 'hams/room-classes.assets_in_rooms_one' : 'hams/room-classes.assets_in_rooms', ['count' => $ticked->count()]) }}</span></p>
                    <p class="fill-departments" data-fill-departments data-unknown="{{ trans('hams/room-classes.no_department') }}">{{ $ticked->flatMap(fn ($room) => $perDepartment($room)->map(fn ($count, $name) => [$name, $count])->values())->groupBy(0)->map(fn ($rows, $name) => ($name ?: trans('hams/room-classes.no_department')).' '.number_format($rows->sum(1)))->implode(', ') }}</p>
                    <p class="fill-departments">{{ trans('hams/room-classes.fill_tags') }}</p>
                </section>
                @if ($undecided->isNotEmpty())
                    <section class="panel type-side" aria-labelledby="undecided-title">
                        <strong id="undecided-title">{{ trans('hams/room-classes.undecided') }}</strong>
                        <p>{{ trans('hams/room-classes.undecided_hint') }}</p>
                        @error('departments')<p class="error" role="alert">{{ $message }}</p>@enderror
                        @if ($undecided->count() > 3)
                            <label>{{ trans('hams/room-classes.undecided_all') }}
                                <select data-department-all><option value="">{{ trans('hams/rooms.list_choose') }}</option>@foreach ($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select></label>
                        @endif
                        @foreach ($undecided as $add)
                            <label>{{ $add->type }}
                                <select name="departments[{{ $add->type_id }}]" required data-department-one>
                                    <option value="">{{ trans('hams/rooms.list_choose') }}</option>
                                    @foreach ($departments as $department)<option value="{{ $department->id }}" @selected((string) old('departments.'.$add->type_id) === (string) $department->id)>{{ $department->name }}</option>@endforeach
                                </select></label>
                        @endforeach
                    </section>
                @endif
                <section class="panel type-side fill-progress" data-fill-progress data-text="{{ trans('hams/room-classes.progress') }}" data-stopped="{{ trans('hams/room-classes.progress_stopped') }}">
                    <strong>{{ trans('hams/room-classes.progress_title') }}</strong>
                    <progress value="0" max="1" hidden aria-label="{{ trans('hams/room-classes.progress_title') }}"></progress>
                    <p role="status" data-fill-text>{{ trans('hams/room-classes.progress_hint') }}</p>
                </section>
            </aside>
        </form>
    @endif
@stop
