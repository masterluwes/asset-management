@extends('hams.shell')
@section('title', trans('hams/room-classes.title'))
@section('crumbs')<a href="{{ route('hams.locations.index') }}">{{ trans('hams/locations.title') }}</a> / @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}">@endpush
@section('shell')
        <main id="main" class="property-main">
            @include('hams.partials.setup-steps', ['step' => 'types'])
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            {{-- Errors shown beside their field are not repeated here. --}}
            @if ($errors->any() && ! $errors->has('name'))<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            <div class="page-head">
                <h1>{{ trans('hams/room-classes.title') }}</h1>
                <div class="page-actions">
                    <a class="button" href="{{ route('hams.locations.asset-list.index') }}"><i class="fas fa-list" aria-hidden="true"></i>{{ trans('hams/rooms.list') }}</a>
                    <button type="button" class="button @if ($classes->isNotEmpty()) primary @endif" data-opens="add-class"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/room-classes.add') }}</button>
                </div>
            </div>
            <p class="location-intro">{{ trans('hams/room-classes.intro', ['property' => $property->name]) }}</p>

            @if ($classes->isNotEmpty())
                <ul class="panel type-rows">
                    @foreach ($classes as $class)
                        @php
                            $held = $items->get($class->id, collect());
                            $rooms = $roomCounts[$class->id] ?? 0;
                            $own = $held->whereNotNull('own')->pluck('type')->unique();
                        @endphp
                        <li id="class-{{ $class->id }}">
                            <div class="type-name">
                                <h2>{{ $class->name }}</h2>
                                <p>{{ $held->isEmpty() ? trans('hams/room-classes.holds_nothing') : trans($held->contains('area', 'kitchen') ? 'hams/room-classes.kitchen' : 'hams/room-classes.no_kitchen') }}@if ($own->isNotEmpty()). {{ trans('hams/rooms.own') }}: {{ $own->implode(', ') }}@endif</p>
                            </div>
                            <p class="type-count"><strong>{{ trans_choice('hams/room-classes.asset_count', $held->sum('quantity'), ['count' => $held->sum('quantity')]) }}</strong><span>{{ trans('hams/room-classes.in_each') }}</span></p>
                            <p class="type-count"><strong>{{ trans_choice('hams/room-classes.rooms', $rooms, ['count' => $rooms]) }}</strong></p>
                            <div class="row-actions">
                                @if ($rooms === 0)<button type="button" class="button small" data-opens="remove-class-{{ $class->id }}">{{ trans('hams/locations.remove') }}<span class="sr-only"> {{ $class->name }}</span></button>@endif
                                <button type="button" class="button small" data-opens="rename-class-{{ $class->id }}">{{ trans('hams/room-classes.rename') }}<span class="sr-only"> {{ $class->name }}</span></button>
                                <button type="button" class="button small" data-opens="add-class" data-copy-from="{{ $class->id }}">{{ trans('hams/room-classes.copy_button') }}<span class="sr-only"> {{ $class->name }}</span></button>
                                <a class="button small" href="{{ route('hams.locations.classes.edit', $class->id) }}">{{ trans('hams/room-classes.edit') }}<span class="sr-only"> {{ $class->name }}</span></a>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="type-note">{{ trans('hams/room-classes.only_yours') }}</p>
            @else
                <section class="panel">
                    <div class="empty">
                        <strong>{{ trans('hams/room-classes.none') }}</strong>
                        <p>{{ trans('hams/room-classes.none_hint') }}</p>
                        <p class="room-list">{{ implode(', ', array_keys(\App\Helpers\HamsRoomTypes::USUAL)) }}</p>
                        <form method="post" action="{{ route('hams.locations.classes.starter') }}">@csrf<button class="button primary">{{ trans('hams/room-classes.starter') }}</button></form>
                    </div>
                </section>
            @endif

            @foreach ($classes as $class)
                @php($renameSent = (string) old('renaming') === (string) $class->id)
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
                @if (($roomCounts[$class->id] ?? 0) === 0)
                    <x-hams-dialog id="remove-class-{{ $class->id }}" :title="trans('hams/room-classes.remove')">
                        <form method="post" action="{{ route('hams.locations.classes.destroy', $class->id) }}" class="property-fields">
                            @csrf @method('DELETE')
                            <p>{{ trans('hams/room-classes.remove_confirm', ['name' => $class->name]) }}</p>
                            <x-hams-dialog-buttons :label="trans('hams/room-classes.remove')" danger />
                        </form>
                    </x-hams-dialog>
                @endif
            @endforeach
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
