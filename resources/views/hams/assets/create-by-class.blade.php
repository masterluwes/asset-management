@extends('hams.assets.layout')
@section('title', trans('hams/room-classes.register'))
@push('head')<script defer src="{{ asset('hams/asset-form.js') }}?v={{ filemtime(public_path('hams/asset-form.js')) }}"></script>@endpush
@section('crumbs')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endsection
@section('page')
    @php
        // Errors shown beside their field are not repeated in the banner.
        $elsewhere = collect($errors->keys())->diff(['room_class_id', 'floor_ids', 'department_id', 'purchase_date', 'supplier', 'order_number']);
        $preview = session('classPreview');
        // After a submit, only the floors that were ticked stay ticked (none, if all were unticked).
        $ticked = old('room_class_id') !== null ? array_map('strval', array_filter((array) old('floor_ids', []), 'is_scalar')) : null;
        $value = fn (string $field) => is_string(old($field)) ? old($field) : '';
    @endphp
    @if ($elsewhere->isNotEmpty())<p class="feedback error" role="alert">{{ $errors->first($elsewhere->first()) }}</p>@endif
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ trans('hams/room-classes.register') }}</h2></header>
        @if ($classes->isEmpty())
            <div class="empty"><strong>{{ trans('hams/room-classes.no_classes') }}</strong><p>{{ trans('hams/room-classes.no_classes_hint') }}</p>
                @if (auth()->user()->hamsCan('manage_rooms'))<p><a class="button primary" href="{{ route('hams.locations.classes.index') }}">{{ trans('hams/room-classes.title') }}</a></p>@endif</div>
        @else
            <div class="property-fields">
                <p>{{ trans('hams/room-classes.register_intro') }}</p>
                <form method="get" action="{{ route('hams.assets.create-by-class') }}" class="inline-fields">
                    <label>{{ trans('hams/room-classes.room_class') }}
                        <select name="class" required @error('room_class_id') aria-invalid="true" @enderror>
                            <option value="">{{ trans('hams/room-classes.choose_class') }}</option>
                            @foreach ($classes as $choice)
                                <option value="{{ $choice->id }}" @selected($class && $class->id === $choice->id)>{{ $choice->name }}</option>
                            @endforeach
                        </select>
                        <small>{{ trans('hams/room-classes.class_hint') }}</small>
                        @error('room_class_id')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <button class="button">{{ trans('hams/room-classes.show_class') }}</button>
                </form>
            </div>
            @if ($class)
                <form method="post" action="{{ route('hams.assets.store-by-class') }}" class="property-fields">
                    @csrf
                    <input type="hidden" name="room_class_id" value="{{ $class->id }}">
                    <fieldset class="form-section">
                        <legend>{{ trans('hams/room-classes.holds') }}</legend>
                        @if ($items->isEmpty())
                            <p>{{ trans('hams/room-classes.class_empty') }}</p>
                        @else
                            <ul class="room-list">
                                @foreach ($items as $item)
                                    <li>{{ $item->quantity }} × {{ $item->model }} <small>{{ $item->type }}{{ $item->area ? ', '.trans('hams/room-classes.areas.'.$item->area) : '' }}{{ $item->type_code ? '' : ' ('.trans('hams/departments.types.no_code').')' }}</small></li>
                                @endforeach
                            </ul>
                        @endif
                    </fieldset>
                    <fieldset class="form-section room-choices" @error('floor_ids') aria-invalid="true" @enderror aria-describedby="floors-hint">
                        <legend>{{ trans('hams/room-classes.floors') }} *</legend>
                        <small id="floors-hint">{{ trans('hams/room-classes.floors_hint') }}</small>
                        @error('floor_ids')<span class="error">{{ $message }}</span>@enderror
                        <div class="room-grid">
                            @foreach ($floors as $floor)
                                @php($count = $roomCounts[$floor->id] ?? 0)
                                <label class="room-choice"><input type="checkbox" name="floor_ids[]" value="{{ $floor->id }}" @disabled($count === 0)
                                    @checked($count > 0 && ($ticked === null || in_array((string) $floor->id, $ticked, true)))>
                                    <span>{{ $floor->name }} · {{ $count ? trans_choice('hams/room-classes.floor_rooms', $count, ['count' => $count]) : trans('hams/room-classes.floor_none') }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset class="form-section">
                        <legend>{{ trans('hams/assets.group_where') }}</legend>
                        @include('hams.assets.department-select', ['required' => true])
                    </fieldset>
                    <fieldset class="form-section">
                        <legend>{{ trans('hams/assets.group_purchase') }}</legend>
                        <div class="formgrid">
                            <label>{{ trans('hams/assets.purchase_date') }}
                                <input type="date" name="purchase_date" required max="{{ \App\Helpers\HamsTime::today() }}" value="{{ $value('purchase_date') }}" @error('purchase_date') aria-invalid="true" @enderror>
                                <small>{{ trans('hams/assets.purchase_date_hint') }}</small>
                                @error('purchase_date')<span class="error">{{ $message }}</span>@enderror
                            </label>
                            <label>{{ trans('hams/assets.order_number') }}
                                <input name="order_number" maxlength="191" autocomplete="off" value="{{ $value('order_number') }}" @error('order_number') aria-invalid="true" @enderror>
                                @error('order_number')<span class="error">{{ $message }}</span>@enderror
                            </label>
                            <label>{{ trans('hams/assets.supplier') }}
                                <input name="supplier" maxlength="255" list="hams-suppliers" autocomplete="off" value="{{ $value('supplier') }}" @error('supplier') aria-invalid="true" @enderror>
                                <datalist id="hams-suppliers">@foreach ($suppliers as $supplier)<option value="{{ $supplier }}">@endforeach</datalist>
                                <small>{{ trans('hams/assets.supplier_hint') }}</small>
                                @error('supplier')<span class="error">{{ $message }}</span>@enderror
                            </label>
                        </div>
                    </fieldset>
                    @if ($preview)
                        <section class="register-preview" aria-labelledby="class-preview-title">
                            <h3 id="class-preview-title">{{ trans('hams/room-classes.preview_title') }}</h3>
                            @if ($preview['changed'] ?? false)<p class="feedback error" role="alert">{{ trans('hams/room-classes.preview_changed') }}</p>@endif
                            <p>{{ trans('hams/room-classes.preview_intro') }}</p>
                            @foreach ($preview['floors'] as $floorName => $floorRooms)
                                <table class="preview-table">
                                    <caption>{{ $floorName }}</caption>
                                    <thead><tr><th scope="col">{{ trans('hams/assets.room') }}</th><th scope="col">{{ trans('hams/assets.tag') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($floorRooms as $roomNumber => $tags)
                                            <tr><td>{{ $roomNumber }}</td><td>@foreach ($tags as $tag)<span class="asset-tag">{{ $tag }}</span>@if (! $loop->last), @endif @endforeach</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endforeach
                            <small>{{ trans('hams/room-classes.preview_change') }}</small>
                            <input type="hidden" name="confirmed" value="{{ $preview['token'] }}">
                        </section>
                    @endif
                    <div class="filter-actions">
                        <button class="button primary" @disabled($items->isEmpty())>{{ $preview ? trans('hams/room-classes.confirm', \App\Http\Controllers\HamsAssetController::classCounts($preview['assets'], $preview['rooms'])) : trans('hams/room-classes.preview_button') }}</button>
                        <a class="button" href="{{ route('hams.assets.index') }}">{{ trans('hams/locations.cancel') }}</a>
                    </div>
                </form>
            @endif
        @endif
    </section>
@stop
