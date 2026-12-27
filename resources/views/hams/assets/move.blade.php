@extends('hams.assets.layout')
@section('title', trans('hams/assets.move'))
@section('crumbs')<a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->asset_tag }}</a> / @endsection
@section('page')
    @include('hams.partials.top-error', ['beside' => ['room_id', 'reason']])
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ $asset->name ?: $asset->model }} &middot; {{ $asset->asset_tag }}</h2></header>
        <form method="post" action="{{ route('hams.assets.move', $asset->id) }}" class="property-fields">
            @csrf
            <input type="hidden" name="version" value="{{ (is_string(old('version')) ? old('version') : $version) }}">
            <p>{{ $asset->room ? trans('hams/assets.now_in', ['place' => (ctype_digit((string) $asset->floor) ? trans('hams/assets.floor_label', ['floor' => $asset->floor]) : $asset->floor).' · '.trans('hams/assets.room_label', ['room' => $asset->room])]) : trans('hams/assets.not_placed') }}</p>
            @include('hams.assets.room-picker', ['current' => $asset->location_id])
            <label>{{ trans('hams/assets.reason_optional') }}
                <textarea name="reason" maxlength="500" rows="2" @error('reason') aria-invalid="true" @enderror>{{ (is_string(old('reason')) ? old('reason') : '') }}</textarea>
                @error('reason')<span class="error">{{ $message }}</span>@enderror
            </label>
            <div class="filter-actions">
                <button class="button primary">{{ trans('hams/assets.move_submit') }}</button>
                <a class="button" href="{{ route('hams.assets.show', $asset->id) }}">{{ trans('hams/locations.cancel') }}</a>
            </div>
        </form>
    </section>
@stop
