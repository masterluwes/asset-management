@extends('hams.shell')
@section('title', trans('hams/departments.types.title'))
@push('head')<script defer src="{{ asset('hams/departments.js') }}"></script>@endpush
@section('shell')
        @php($missing = $types->whereNull('hams_code')->count())
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @error('model')<p class="feedback error" role="alert">{{ $message }}</p>@enderror
            @error('codes')<p class="feedback error" role="alert">{{ $message }}</p>@enderror
            <div class="page-head"><h1>{{ trans('hams/departments.types.title') }}</h1><div class="page-actions"><a class="button primary" href="{{ route('hams.asset-types.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/departments.types.add') }}</a></div></div>
            <p class="location-intro">{{ trans('hams/departments.types.intro') }}</p>

            <form method="post" action="{{ route('hams.asset-types.update') }}" class="panel type-codes">
                @csrf @method('PATCH')
                <header class="panel-head">
                    <h2>{{ trans_choice('hams/departments.types.to_do', $missing, ['count' => $missing]) }}</h2>
                    @if ($missing)<button type="button" class="button" data-fill-codes hidden>{{ trans('hams/departments.types.suggest') }}</button>@endif
                </header>
                <ul>
                    @foreach ($types as $type)
                        <li>
                            <span><strong>{{ $type->name }}</strong>
                                <details class="type-models"><summary>{{ trans_choice('hams/departments.types.model_count', $type->models, ['count' => $type->models]) }}<span class="sr-only"> {{ $type->name }}</span></summary>
                                    @foreach ($models->get($type->id, []) as $model)
                                        <p><span>{{ $model->name }}</span><button class="link-button" form="remove-model-{{ $model->id }}" aria-label="{{ trans('hams/departments.types.remove_model', ['model' => $model->name]) }}">{{ trans('hams/locations.remove') }}</button></p>
                                    @endforeach
                                    <a href="{{ route('hams.asset-types.create', ['type' => $type->id]) }}">{{ trans('hams/departments.types.add') }}</a>
                                </details></span>
                            <label class="type-area"><span class="sr-only">{{ trans('hams/departments.types.area_for', ['name' => $type->name]) }}</span>
                                <select name="areas[{{ $type->id }}]" title="{{ trans('hams/departments.types.area') }}" @error('areas.'.$type->id) aria-invalid="true" @enderror>
                                    <option value="">{{ trans('hams/departments.types.no_area') }}</option>
                                    @foreach (\App\Helpers\HamsRoomTypes::AREAS as $area)
                                        <option value="{{ $area }}" @selected(old('areas.'.$type->id, $type->hams_area) === $area)>{{ trans('hams/room-classes.areas.'.$area) }}</option>
                                    @endforeach
                                </select>
                                @error('areas.'.$type->id)<span class="error">{{ $message }}</span>@enderror
                            </label>
                            @if ($type->hams_code)
                                <b class="type-code">{{ $type->hams_code }}</b>
                            @else
                                <label><span class="sr-only">{{ trans('hams/departments.types.code_for', ['name' => $type->name]) }}</span>
                                    <input name="codes[{{ $type->id }}]" value="{{ is_string(old('codes.'.$type->id)) ? old('codes.'.$type->id) : '' }}" maxlength="4" pattern="[A-Za-z]{2,4}" title="{{ trans('hams/departments.code_format') }}" autocomplete="off" autocapitalize="characters" data-suggested="{{ $suggestions[$type->name] ?? '' }}" @error('codes.'.$type->id) aria-invalid="true" @enderror>
                                    @error('codes.'.$type->id)<span class="error">{{ $message }}</span>@enderror
                                </label>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($types->isNotEmpty())
                    <div class="save-bar"><small>{{ $missing ? trans('hams/departments.types.save_hint') : '' }}</small><button class="button primary">{{ trans('hams/departments.types.save') }}</button></div>
                @endif
            </form>
            @foreach ($models->collapse() as $model)<form id="remove-model-{{ $model->id }}" method="post" action="{{ route('hams.asset-types.models.destroy', $model->id) }}">@csrf @method('DELETE')</form>@endforeach
        </main>
@stop
