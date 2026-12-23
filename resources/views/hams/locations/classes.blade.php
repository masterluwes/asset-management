@extends('hams.shell')
@section('title', trans('hams/room-classes.title'))
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            {{-- Errors shown beside their field are not repeated here. --}}
            @if ($errors->any() && ! $errors->hasAny(['name', 'model_id', 'quantity']))<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            <div class="page-head"><h1>{{ trans('hams/room-classes.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
            <p class="location-intro">{{ trans('hams/room-classes.intro', ['property' => $property->name]) }} <a href="{{ route('hams.locations.index') }}">{{ trans('hams/room-classes.back') }}</a></p>

            <div class="directory-grid">
                <div>
                    @forelse ($classes as $class)
                        @php
                            $held = $items->get($class->id, collect());
                            $rooms = $roomCounts[$class->id] ?? 0;
                            // Typed values and errors come back only to the form of the class they were sent for.
                            $itemsSent = (string) old('item_class') === (string) $class->id;
                            $renameSent = (string) old('renaming') === (string) $class->id;
                        @endphp
                        <section class="panel" id="class-{{ $class->id }}">
                            <header class="panel-head">
                                <h2>{{ $class->name }}</h2>
                                <small>{{ trans_choice('hams/room-classes.rooms', $rooms, ['count' => $rooms]) }}</small>
                            </header>
                            <div class="property-fields">
                                <h3>{{ trans('hams/room-classes.holds') }}</h3>
                                @if ($held->isEmpty())
                                    <p>{{ trans('hams/room-classes.holds_nothing') }}</p>
                                @else
                                    <ul class="room-list">
                                        @foreach ($held as $item)
                                            <li>{{ $item->quantity }} × {{ $item->model }} <small>{{ $item->type }}</small></li>
                                        @endforeach
                                    </ul>
                                @endif
                                <form method="post" action="{{ route('hams.locations.classes.items', $class->id) }}" class="formgrid">
                                    @csrf
                                    <input type="hidden" name="item_class" value="{{ $class->id }}">
                                    <label>{{ trans('hams/assets.model') }}
                                        <select name="model_id" required @if ($itemsSent && $errors->has('model_id')) aria-invalid="true" @endif>
                                            <option value="">{{ trans('hams/assets.choose_model') }}</option>
                                            @foreach ($models->groupBy('type') as $type => $choices)
                                                <optgroup label="{{ $type }}">
                                                    @foreach ($choices as $choice)
                                                        <option value="{{ $choice->id }}" @selected($itemsSent && (string) old('model_id') === (string) $choice->id)>{{ $choice->name }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        @if ($itemsSent && $errors->has('model_id'))<span class="error">{{ $errors->first('model_id') }}</span>@endif
                                    </label>
                                    <label>{{ trans('hams/room-classes.quantity') }}
                                        <input type="number" name="quantity" required min="0" max="{{ \App\Http\Controllers\HamsRoomClassController::MAX_QUANTITY }}"
                                            value="{{ $itemsSent && is_scalar(old('quantity')) ? old('quantity') : 1 }}" @if ($itemsSent && $errors->has('quantity')) aria-invalid="true" @endif>
                                        <small>{{ trans('hams/room-classes.quantity_hint', ['max' => \App\Http\Controllers\HamsRoomClassController::MAX_QUANTITY]) }}</small>
                                        @if ($itemsSent && $errors->has('quantity'))<span class="error">{{ $errors->first('quantity') }}</span>@endif
                                    </label>
                                    <div class="filter-actions"><button class="button primary">{{ trans('hams/room-classes.set_item') }}</button></div>
                                </form>
                                <details @if ($renameSent && $errors->rename->any()) open @endif>
                                    <summary>{{ trans('hams/room-classes.rename') }}</summary>
                                    <form method="post" action="{{ route('hams.locations.classes.update', $class->id) }}" class="inline-fields">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="renaming" value="{{ $class->id }}">
                                        <label>{{ trans('hams/room-classes.name') }}
                                            <input name="name" required maxlength="50" value="{{ $renameSent && is_string(old('name')) ? old('name') : $class->name }}" @if ($renameSent && $errors->rename->any()) aria-invalid="true" @endif>
                                            @if ($renameSent && $errors->rename->any())<span class="error">{{ $errors->rename->first('name') }}</span>@endif
                                        </label>
                                        <button class="button">{{ trans('hams/room-classes.save') }}</button>
                                    </form>
                                </details>
                                @if ($rooms === 0)
                                    <details>
                                        <summary>{{ trans('hams/room-classes.remove') }}</summary>
                                        <form method="post" action="{{ route('hams.locations.classes.destroy', $class->id) }}" class="inline-fields">
                                            @csrf @method('DELETE')
                                            <p>{{ trans('hams/room-classes.remove_confirm', ['name' => $class->name]) }}</p>
                                            <button class="button danger">{{ trans('hams/room-classes.remove') }}</button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        </section>
                    @empty
                        <section class="panel">
                            <div class="empty">
                                <strong>{{ trans('hams/room-classes.none') }}</strong>
                                <p>{{ trans('hams/room-classes.none_hint') }}</p>
                                <p class="room-list">{{ implode(', ', \App\Http\Controllers\HamsRoomClassController::STARTER) }}</p>
                                <form method="post" action="{{ route('hams.locations.classes.starter') }}">
                                    @csrf
                                    <button class="button primary">{{ trans('hams/room-classes.starter') }}</button>
                                </form>
                            </div>
                        </section>
                    @endforelse
                </div>

                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/room-classes.add') }}</h2></header>
                    <form method="post" action="{{ route('hams.locations.classes.store') }}" class="property-fields">
                        @csrf
                        <label>{{ trans('hams/room-classes.name') }}
                            <input name="name" required maxlength="50" value="{{ is_string(old('name')) && old('renaming') === null ? old('name') : '' }}" @error('name') aria-invalid="true" @enderror>
                            <small>{{ trans('hams/room-classes.name_hint') }}</small>
                            @error('name')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <div class="filter-actions"><button class="button">{{ trans('hams/room-classes.add') }}</button></div>
                    </form>
                </section>
            </div>
        </main>
@stop
