@extends('hams.assets.layout')
@include('hams.assets.heading')
@section('crumbs')@if (auth()->user()->hamsRole() === 'property')<a href="{{ session('hams.asset_list', route('hams.assets.index')) }}">{{ trans('hams/assets.title') }}</a> / @endif @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    <div class="directory-grid">
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams/assets.files') }}</h2></header>
            <p class="pad">{{ trans('hams/assets.files_intro') }}</p>
            @forelse ($files as $file)
                <article class="event">
                    <strong><a href="{{ route('hams.assets.files.download', [$asset->id, $file->id]) }}">{{ $originalNames[$file->filename] ?? $file->filename }}</a></strong>
                    <small>{{ trans('hams/assets.file_added_by') }} {{ trim($file->first_name.' '.$file->last_name) }} &middot; {{ \App\Helpers\HamsTime::dateTime($file->created_at) }}</small>
                    @if ($file->note)<p>{{ $file->note }}</p>@endif
                </article>
            @empty
                <div class="pad">
                    <p><strong>{{ trans('hams/assets.files_none') }}</strong></p>
                    <p>{{ trans('hams/assets.files_none_hint') }}</p>
                    @if ($canUpload)<a class="button primary" href="#file">{{ trans('hams/assets.files_add') }}</a>@endif
                </div>
            @endforelse
        </section>

        @if ($canUpload)
            <section class="panel">
                <header class="panel-head"><h2>{{ trans('hams/assets.files_add') }}</h2></header>
                <form method="post" action="{{ route('hams.assets.files.store', $asset->id) }}" enctype="multipart/form-data" class="property-fields">
                    @csrf
                    <label>{{ trans('hams/assets.files_choose_label') }}
                        <input type="file" id="file" name="file[]" multiple required @if ($errors->has('file') || $errors->has('file.*')) aria-invalid="true" @endif>
                        <small>{{ trans('hams/assets.files_choose_hint', ['max' => $maxSize]) }}</small>
                        @if ($errors->has('file') || $errors->has('file.*'))<span class="error">{{ $errors->first('file') ?: $errors->first('file.*') }}</span>@endif
                    </label>
                    <label>{{ trans('hams/assets.files_notes') }}
                        <input name="notes" maxlength="500" value="{{ (is_string(old('notes')) ? old('notes') : '') }}">
                        <small>{{ trans('hams/assets.files_notes_hint') }}</small>
                        @error('notes')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <button class="button primary">{{ trans('hams/assets.files_submit') }}</button>
                </form>
            </section>
        @endif
    </div>
@stop
