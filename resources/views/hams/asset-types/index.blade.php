@extends('hams.shell')
@section('title', trans('hams/departments.types.title'))
@push('head')<script defer src="{{ asset('hams/departments.js') }}"></script>@endpush
@section('shell')
        @php($missing = $types->whereNull('hams_code')->count())
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @error('codes')<p class="feedback error" role="alert">{{ $message }}</p>@enderror
            <div class="page-head"><h1>{{ trans('hams/departments.types.title') }}</h1></div>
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
                            <span><strong>{{ $type->name }}</strong><small>{{ trans_choice('hams/departments.types.model_count', $type->models, ['count' => $type->models]) }}</small></span>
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
                @if ($missing)
                    <div class="save-bar"><small>{{ trans('hams/departments.types.save_hint') }}</small><button class="button primary">{{ trans('hams/departments.types.save') }}</button></div>
                @endif
            </form>
        </main>
@stop
