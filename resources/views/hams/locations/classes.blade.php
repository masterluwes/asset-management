@extends('hams.shell')
@section('title', trans('hams/room-classes.title'))
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            {{-- Errors shown beside their field are not repeated here. --}}
            @if ($errors->any() && ! $errors->hasAny(['name', 'model_id', 'quantity', 'area']))<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            <div class="page-head">
                <h1>{{ trans('hams/room-classes.title') }}</h1>
                <div class="page-actions">
                    <a class="button" href="{{ route('hams.locations.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/room-classes.back') }}</a>
                    <button type="button" class="button @if ($classes->isNotEmpty()) primary @endif" data-opens="add-class"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/room-classes.add') }}</button>
                </div>
            </div>
            <p class="location-intro">{{ trans('hams/room-classes.intro', ['property' => $property->name]) }}</p>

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
                                <h2>{{ $class->name }} <small>{{ trans_choice('hams/room-classes.rooms', $rooms, ['count' => $rooms]) }}</small></h2>
                                <div class="row-actions">
                                    <button type="button" class="button small" data-opens="rename-class-{{ $class->id }}"><i class="fas fa-pen" aria-hidden="true"></i>{{ trans('hams/room-classes.rename') }}<span class="sr-only"> {{ $class->name }}</span></button>
                                    @if ($rooms === 0)<button type="button" class="button small danger" data-opens="remove-class-{{ $class->id }}"><i class="fas fa-trash" aria-hidden="true"></i>{{ trans('hams/locations.remove') }}<span class="sr-only"> {{ $class->name }}</span></button>@endif
                                </div>
                            </header>
                            <div class="property-fields">
                                <h3>{{ trans('hams/room-classes.holds') }}</h3>
                                @if ($held->isEmpty())
                                    <p>{{ trans('hams/room-classes.holds_nothing') }}</p>
                                    <form method="post" action="{{ route('hams.locations.classes.fill', $class->id) }}" class="formgrid class-item">
                                        @csrf
                                        <label>{{ trans('hams/room-classes.copy') }}
                                            <select name="new_type_copy" required>
                                                <option value="">{{ trans('hams/room-classes.choose') }}</option>
                                                @include('hams.locations.class-copy-options', ['ownClasses' => $choices->except($class->id), 'usualClasses' => $usual, 'copied' => ''])
                                            </select>
                                        </label>
                                        <div><button class="button">{{ trans('hams/room-classes.fill') }}</button></div>
                                    </form>
                                @else
                                    <div class="area-lists">
                                        @foreach ($held->groupBy(fn ($item) => $item->area ?? '') as $area => $areaItems)
                                            <section>
                                                <h4>{{ $area === '' ? trans('hams/room-classes.area_other') : trans('hams/room-classes.areas.'.$area) }}</h4>
                                                <ul class="room-list">
                                                    @foreach ($areaItems as $item)
                                                        <li>{{ $item->quantity }} × {{ $item->model }}@unless (\Illuminate\Support\Str::contains($item->model, $item->type, true)) <small>{{ $item->type }}</small>@endunless</li>
                                                    @endforeach
                                                </ul>
                                            </section>
                                        @endforeach
                                    </div>
                                @endif
                                <form method="post" action="{{ route('hams.locations.classes.items', $class->id) }}" class="formgrid class-item">
                                    @csrf
                                    <input type="hidden" name="item_class" value="{{ $class->id }}">
                                    <label>{{ trans('hams/assets.model') }}
                                        <select name="model_id" required @if ($itemsSent && $errors->has('model_id')) aria-invalid="true" @endif>
                                            <option value="">{{ trans('hams/assets.choose_model') }}</option>
                                            @foreach ($models->groupBy('type') as $type => $typeModels)
                                                <optgroup label="{{ $type }}">
                                                    @foreach ($typeModels as $choice)
                                                        <option value="{{ $choice->id }}" @selected($itemsSent && (string) old('model_id') === (string) $choice->id)>{{ $choice->name }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        @if ($itemsSent && $errors->has('model_id'))<span class="error">{{ $errors->first('model_id') }}</span>@endif
                                    </label>
                                    <label>{{ trans('hams/room-classes.area') }}
                                        <select name="area" @if ($itemsSent && $errors->has('area')) aria-invalid="true" @endif>
                                            <option value="">{{ trans('hams/room-classes.area_usual') }}</option>
                                            @foreach (\App\Helpers\HamsRoomTypes::AREAS as $area)
                                                <option value="{{ $area }}" @selected($itemsSent && old('area') === $area)>{{ trans('hams/room-classes.areas.'.$area) }}</option>
                                            @endforeach
                                        </select>
                                        @if ($itemsSent && $errors->has('area'))<span class="error">{{ $errors->first('area') }}</span>@endif
                                    </label>
                                    <label>{{ trans('hams/room-classes.quantity') }}
                                        <input type="number" name="quantity" required min="0" max="{{ \App\Http\Controllers\HamsRoomClassController::MAX_QUANTITY }}"
                                            value="{{ $itemsSent && is_scalar(old('quantity')) ? old('quantity') : 1 }}" @if ($itemsSent && $errors->has('quantity')) aria-invalid="true" @endif>
                                        <small>{{ trans('hams/room-classes.quantity_hint', ['max' => \App\Http\Controllers\HamsRoomClassController::MAX_QUANTITY]) }}</small>
                                        @if ($itemsSent && $errors->has('quantity'))<span class="error">{{ $errors->first('quantity') }}</span>@endif
                                    </label>
                                    <div><button class="button">{{ trans('hams/room-classes.set_item') }}</button></div>
                                </form>
                            </div>
                        </section>
                        <x-hams-dialog id="rename-class-{{ $class->id }}" :title="trans('hams/departments.rename_title', ['name' => $class->name])" :open="$renameSent && $errors->rename->any()">
                            <form method="post" action="{{ route('hams.locations.classes.update', $class->id) }}" class="property-fields">
                                @csrf @method('PATCH')
                                <input type="hidden" name="renaming" value="{{ $class->id }}">
                                <label>{{ trans('hams/room-classes.name') }}
                                    <input name="name" required maxlength="50" value="{{ $renameSent && is_string(old('name')) ? old('name') : $class->name }}" @if ($renameSent && $errors->rename->any()) aria-invalid="true" @endif>
                                    @if ($renameSent && $errors->rename->any())<span class="error">{{ $errors->rename->first('name') }}</span>@endif
                                </label>
                                <x-hams-dialog-buttons :label="trans('hams/room-classes.save')" />
                            </form>
                        </x-hams-dialog>
                        @if ($rooms === 0)
                            <x-hams-dialog id="remove-class-{{ $class->id }}" :title="trans('hams/room-classes.remove')">
                                <form method="post" action="{{ route('hams.locations.classes.destroy', $class->id) }}" class="property-fields">
                                    @csrf @method('DELETE')
                                    <p>{{ trans('hams/room-classes.remove_confirm', ['name' => $class->name]) }}</p>
                                    <x-hams-dialog-buttons :label="trans('hams/room-classes.remove')" danger />
                                </form>
                            </x-hams-dialog>
                        @endif
                    @empty
                        <section class="panel">
                            <div class="empty">
                                <strong>{{ trans('hams/room-classes.none') }}</strong>
                                <p>{{ trans('hams/room-classes.none_hint') }}</p>
                                <p class="room-list">{{ implode(', ', array_keys(\App\Helpers\HamsRoomTypes::USUAL)) }}</p>
                                <form method="post" action="{{ route('hams.locations.classes.starter') }}">
                                    @csrf
                                    <button class="button primary">{{ trans('hams/room-classes.starter') }}</button>
                                </form>
                            </div>
                        </section>
                    @endforelse

            {{-- A name refused for the Add form is in the default error bag; a refused rename has its own. --}}
            <x-hams-dialog id="add-class" :title="trans('hams/room-classes.add')" :open="$errors->has('name')">
                    <form method="post" action="{{ route('hams.locations.classes.store') }}" class="property-fields">
                        @csrf
                        <label>{{ trans('hams/room-classes.name') }}
                            <input name="name" required maxlength="50" value="{{ is_string(old('name')) && old('renaming') === null ? old('name') : '' }}" @error('name') aria-invalid="true" @enderror>
                            <small>{{ trans('hams/room-classes.name_hint') }}</small>
                            @error('name')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        @include('hams.locations.class-copy', ['sent' => old('renaming') === null, 'ownClasses' => $choices, 'usualClasses' => $usual])
                        <x-hams-dialog-buttons :label="trans('hams/room-classes.add')" />
                    </form>
            </x-hams-dialog>
        </main>
@stop
