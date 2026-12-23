@extends('hams.assets.layout')
@section('title', trans('hams/assets.retire'))
@section('crumbs')<a href="{{ route('hams.assets.show', $asset->id) }}">{{ $asset->asset_tag }}</a> / @endsection
@section('page')
    @include('hams.partials.top-error', ['beside' => ['note', 'reason', 'retired_on']])
    <section class="panel register-panel">
        <header class="panel-head"><h2>{{ $asset->asset_tag }} &middot; {{ $asset->name ?: $asset->model }}</h2></header>
        <form method="post" action="{{ route('hams.assets.retire', $asset->id) }}" class="property-fields">
            @csrf
            <input type="hidden" name="version" value="{{ (is_string(old('version')) ? old('version') : $version) }}">
            <p>{{ trans('hams/assets.retire_intro', ['tag' => $asset->asset_tag]) }}</p>
            <label>{{ trans('hams/assets.retire_reason') }}
                <select name="reason" required @error('reason') aria-invalid="true" @enderror>
                    <option value="">{{ trans('hams/assets.choose_reason') }}</option>
                    @foreach (\App\Http\Controllers\HamsAssetRecordController::RETIRE_REASONS as $reason)
                        <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ trans('hams/assets.retire_reasons.'.$reason) }}</option>
                    @endforeach
                </select>
                @error('reason')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label>{{ trans('hams/assets.retire_note') }}
                <textarea name="note" maxlength="500" rows="2" @error('note') aria-invalid="true" @enderror>{{ (is_string(old('note')) ? old('note') : '') }}</textarea>
                <small>{{ trans('hams/assets.retire_note_hint') }}</small>
                @error('note')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label>{{ trans('hams/assets.retired_on') }}
                <input type="date" name="retired_on" required max="{{ \App\Helpers\HamsTime::today() }}" value="{{ (is_string(old('retired_on')) ? old('retired_on') : \App\Helpers\HamsTime::today()) }}">
                @error('retired_on')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="check"><input type="checkbox" name="confirm" value="1" required> {{ trans('hams/assets.retire_confirm') }}</label>
            <div class="filter-actions">
                <button class="button danger">{{ trans('hams/assets.retire') }}</button>
                <a class="button" href="{{ route('hams.assets.show', $asset->id) }}">{{ trans('hams/locations.cancel') }}</a>
            </div>
        </form>
    </section>
@stop
