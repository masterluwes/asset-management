@extends('hams.shell')
@section('title', trans('hams/departments.title'))
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            <div class="page-head"><h1>{{ trans('hams/departments.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
            <p class="location-intro">{{ trans('hams/departments.intro', ['property' => $property->name]) }}</p>

            <div class="directory-grid">
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/departments.title') }}</h2></header>
                    @if ($departments->isEmpty())
                        <div class="empty"><strong>{{ trans('hams/departments.none') }}</strong><p>{{ trans('hams/departments.none_hint') }}</p></div>
                    @else
                        <table class="sample-table">
                            <thead><tr>
                                <th>{{ trans('hams/departments.name') }}</th><th>{{ trans('hams/departments.code') }}</th>
                                <th>{{ trans('hams/departments.assets') }}</th><th><span class="sr-only">{{ trans('hams/departments.edit') }}</span></th>
                            </tr></thead>
                            <tbody>
                            @foreach ($departments as $department)
                                <tr>
                                    <td data-label="{{ trans('hams/departments.name') }}"><strong>{{ $department->name }}</strong></td>
                                    <td data-label="{{ trans('hams/departments.code') }}">{{ $department->hams_code }}</td>
                                    <td data-label="{{ trans('hams/departments.assets') }}">{{ $assetCounts[$department->id] ?? 0 }}</td>
                                    <td class="location-actions">
                                        <details>
                                            <summary>{{ trans('hams/departments.edit') }}</summary>
                                            <form method="post" action="{{ route('hams.departments.update', $department->id) }}" class="inline-fields">
                                                @csrf @method('PATCH')
                                                <label>{{ trans('hams/departments.name') }}<input name="name" required maxlength="100" value="{{ $department->name }}"></label>
                                                <small>{{ trans('hams/departments.code_locked') }}</small>
                                                <button class="button primary">{{ trans('hams/departments.save') }}</button>
                                            </form>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>

                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/departments.add') }}</h2></header>
                    <form method="post" action="{{ route('hams.departments.store') }}" class="property-fields">
                        @csrf
                        <label>{{ trans('hams/departments.name') }}
                            <input name="name" required maxlength="100" value="{{ is_string(old('name')) ? old('name') : '' }}" @error('name') aria-invalid="true" @enderror>
                            <small>{{ trans('hams/departments.name_hint') }}</small>
                            @error('name')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <label>{{ trans('hams/departments.code') }}
                            <input name="code" required maxlength="6" pattern="[A-Za-z0-9]{2,6}" autocomplete="off" value="{{ is_string(old('code')) ? old('code') : '' }}" @error('code') aria-invalid="true" @enderror>
                            <small>{{ trans('hams/departments.code_hint') }}</small>
                            @error('code')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <button class="button primary">{{ trans('hams/departments.add') }}</button>
                    </form>
                </section>
            </div>
        </main>
@stop
