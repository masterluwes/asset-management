@extends('hams.assets.layout')
@section('title', trans('hams/assets.request_model'))
@section('crumbs')<a href="{{ route('hams.assets.create') }}">{{ trans('hams/assets.register') }}</a> / @endsection
@section('page')
    @if ($errors->any() && ! $errors->hasAny(['model']))<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ trans('hams/assets.request_model') }}</h2></header>
        <form method="post" action="{{ route('hams.assets.request-model.send') }}" class="property-fields">
            @csrf
            <p>{{ trans('hams/assets.request_intro') }}</p>
            <label>{{ trans('hams/assets.model') }}
                <input name="model" maxlength="150" required value="{{ (is_string(old('model')) ? old('model') : '') }}" @error('model') aria-invalid="true" @enderror>
                @error('model')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label>{{ trans('hams/assets.maker_optional') }}
                <input name="maker" maxlength="100" value="{{ (is_string(old('maker')) ? old('maker') : '') }}">
            </label>
            <label>{{ trans('hams/assets.request_details_optional') }}
                <textarea name="details" rows="3" maxlength="1000">{{ (is_string(old('details')) ? old('details') : '') }}</textarea>
                <small>{{ trans('hams/assets.request_details_hint') }}</small>
            </label>
            <div class="filter-actions">
                <button class="button primary">{{ trans('hams/assets.request_send') }}</button>
                <a class="button" href="{{ route('hams.assets.create') }}">{{ trans('hams/locations.cancel') }}</a>
            </div>
        </form>
    </section>
@stop
