@extends('hams.shell')
@section('title', $class->name)
@section('crumbs')<a href="{{ route('hams.locations.classes.index') }}">{{ trans('hams/room-classes.title') }}</a> / @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}"><script defer src="{{ asset('hams/rooms.js') }}?v={{ filemtime(public_path('hams/rooms.js')) }}"></script>@endpush
@php
    $sent = is_array(old('rows'));
    $n = 0;
    $total = (int) $areas->collapse()->sum('quantity');
@endphp
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @include('hams.partials.top-error', ['beside' => ['own_name', 'own_area', 'own_department', 'own_code']])
            <div class="page-head">
                <div class="page-title"><h1>{{ $class->name }}</h1><p class="page-subtitle">{{ trans('hams/room-classes.edit_hint', ['name' => $class->name]) }}</p></div>
                <div class="page-actions">
                    <a class="button" href="{{ route('hams.locations.classes.index') }}">{{ trans('general.cancel') }}</a>
                    <button class="button primary" form="type-contents">{{ trans('hams/room-classes.contents_save') }}</button>
                </div>
            </div>
            <div class="type-editor" data-type-editor>
                <form method="post" action="{{ route('hams.locations.classes.contents', $class->id) }}" id="type-contents" class="panel">
                    @csrf @method('PUT')
                    @foreach ($areas as $area => $rows)
                        <section data-area="{{ $area }}">
                            <h2 class="room-area">{{ $area === '' ? trans('hams/rooms.own_no_area') : trans('hams/room-classes.areas.'.$area) }} <small data-area-count data-one="{{ trans_choice('hams/room-classes.asset_count', 1) }}" data-many="{{ trans_choice('hams/room-classes.asset_count', 2, ['count' => ':count']) }}"></small></h2>
                            <ul>
                                @foreach ($rows as $row)
                                    @php
                                        $i = $n++;
                                        $on = $sent ? (bool) old("rows.$i.on") : $row->quantity > 0;
                                        $quantity = $sent && is_scalar(old("rows.$i.quantity")) ? old("rows.$i.quantity") : max(1, $row->quantity);
                                        $model = $sent ? (int) old("rows.$i.model_id") : (int) $row->model_id;
                                    @endphp
                                    <li data-type-row @if ($kitchen->has($row->model_id) && $row->area === 'kitchen') data-kitchen-row @endif>
                                        <label class="type-tick"><input type="checkbox" name="rows[{{ $i }}][on]" value="1" @checked($on)> <span>{{ $row->type }}@if ($row->own) <b class="own-badge">{{ trans('hams/rooms.own') }}</b>@endif</span></label>
                                        <input type="hidden" name="rows[{{ $i }}][area]" value="{{ $row->area }}">
                                        @if ($row->models->count() > 1)
                                            <select name="rows[{{ $i }}][model_id]" aria-label="{{ trans('hams/assets.model') }}: {{ $row->type }}">@foreach ($row->models as $choice)<option value="{{ $choice->id }}" @selected($model === (int) $choice->id)>{{ $choice->name }}</option>@endforeach</select>
                                        @else
                                            <input type="hidden" name="rows[{{ $i }}][model_id]" value="{{ $row->model_id }}">
                                        @endif
                                        <span class="type-department">{{ $looksAfter[$row->type_id]->name ?? '' }}</span>
                                        <span class="stepper">
                                            <button type="button" data-step="-1" aria-label="{{ trans('hams/room-classes.less', ['type' => $row->type]) }}">−</button>
                                            <input type="number" inputmode="numeric" name="rows[{{ $i }}][quantity]" min="1" max="{{ \App\Http\Controllers\HamsRoomClassController::MAX_QUANTITY }}" value="{{ $quantity }}" aria-label="{{ trans('hams/room-classes.how_many', ['type' => $row->type]) }}">
                                            <button type="button" data-step="1" aria-label="{{ trans('hams/room-classes.more', ['type' => $row->type]) }}">+</button>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </form>
                <aside>
                    <section class="panel type-total">
                        <p><strong data-total aria-live="polite">{{ $total }}</strong><span>{{ trans('hams/room-classes.assets_in_each', ['name' => $class->name]) }}</span></p>
                        @if ($kitchen->isNotEmpty())
                            <label class="switch-row"><span><strong>{{ trans('hams/room-classes.kitchen') }}</strong><small>{{ trans('hams/room-classes.kitchen_adds', ['count' => $kitchen->sum()]) }}</small></span><input type="checkbox" role="switch" data-kitchen-switch></label>
                        @endif
                        @if ($rooms)<p class="type-note">{{ trans_choice('hams/room-classes.edit_rooms', $rooms, ['count' => $rooms]) }}</p>@endif
                    </section>
                    <section class="panel type-side">
                        <strong>{{ trans('hams/room-classes.not_listed') }}</strong><p>{{ trans('hams/room-classes.not_listed_hint') }}</p>
                        <button type="button" class="button" data-opens="own-asset"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/rooms.own_add') }}</button>
                        <button type="button" class="button" data-opens="other-area">{{ trans('hams/room-classes.other_area') }}</button>
                    </section>
                </aside>
            </div>
            <x-hams-dialog id="other-area" :title="trans('hams/room-classes.other_area')" :open="$errors->hasAny(['model_id', 'area', 'quantity'])">
                <form method="post" action="{{ route('hams.locations.classes.items', $class->id) }}" class="property-fields">
                    @csrf
                    <label>{{ trans('hams/assets.model') }}
                        <select name="model_id" required><option value="">{{ trans('hams/assets.choose_model') }}</option>
                            @foreach ($areas->collapse()->unique('type_id')->sortBy('type') as $row)@foreach ($row->models as $choice)<option value="{{ $choice->id }}" @selected((string) old('model_id') === (string) $choice->id)>{{ $row->type }}{{ $row->models->count() > 1 ? ' · '.$choice->name : '' }}</option>@endforeach @endforeach
                        </select>
                        @error('model_id')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <div class="formgrid">
                        <label>{{ trans('hams/room-classes.area') }}
                            <select name="area" required>@foreach (\App\Helpers\HamsRoomTypes::AREAS as $area)<option value="{{ $area }}" @selected(old('area') === $area)>{{ trans('hams/room-classes.areas.'.$area) }}</option>@endforeach</select>
                            @error('area')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <label>{{ trans('hams/room-classes.quantity') }}
                            <input type="number" inputmode="numeric" name="quantity" required min="1" max="{{ \App\Http\Controllers\HamsRoomClassController::MAX_QUANTITY }}" value="{{ is_scalar(old('quantity')) ? old('quantity') : 1 }}" @error('quantity') aria-invalid="true" @enderror>
                            @error('quantity')<span class="error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <x-hams-dialog-buttons :label="trans('hams/rooms.add')" />
                </form>
            </x-hams-dialog>
            @include('hams.locations.own-asset', ['typeNames' => $areas->collapse()->pluck('type')->unique()])
        </main>
@stop
