@extends('hams.shell')
@section('title', trans('hams/departments.title'))
@push('head')<script defer src="{{ asset('hams/departments.js') }}"></script>@endpush
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @php($addSent = array_key_exists('code', session()->getOldInput())) {{-- only the Add form sends a code --}}
            @if ($errors->any() && ! ($addSent && $errors->hasAny(['name', 'code'])))<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            <div class="page-head"><h1>{{ trans('hams/departments.title') }}</h1><span>{{ $property->name }} &middot; {{ $property->property_code }}</span></div>
            <p class="location-intro">{{ trans('hams/departments.intro', ['property' => $property->name]) }}</p>

            <div class="directory-grid">
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/departments.title') }}</h2></header>
                    @if ($departments->isEmpty())
                        <div class="empty">
                            <strong>{{ trans('hams/departments.none') }}</strong>
                            <p>{{ trans('hams/departments.none_hint') }}</p>
                            <p class="room-list">{{ collect(\App\Http\Controllers\HamsDepartmentController::STARTER)->map(fn ($code, $name) => $name.' ('.$code.')')->implode(', ') }}</p>
                            <form method="post" action="{{ route('hams.departments.starter') }}">
                                @csrf
                                <button class="button primary">{{ trans('hams/departments.starter') }}</button>
                            </form>
                        </div>
                    @else
                        <table class="sample-table">
                            <thead><tr>
                                <th>{{ trans('hams/departments.name') }}</th><th>{{ trans('hams/departments.code') }}</th>
                                <th>{{ trans('hams/departments.status') }}</th><th>{{ trans('hams/departments.assets') }}</th>
                                <th><span class="sr-only">{{ trans('hams/departments.edit') }}</span></th>
                            </tr></thead>
                            <tbody>
                            @foreach ($departments as $department)
                                <tr>
                                    <td data-label="{{ trans('hams/departments.name') }}"><strong>{{ $department->name }}</strong></td>
                                    <td data-label="{{ trans('hams/departments.code') }}">{{ $department->hams_code }}</td>
                                    <td data-label="{{ trans('hams/departments.status') }}">
                                        <span class="inventory-condition" data-working="{{ $department->hams_active ? 'true' : 'false' }}">{{ trans('hams/departments.'.($department->hams_active ? 'active' : 'inactive')) }}</span>
                                    </td>
                                    <td data-label="{{ trans('hams/departments.assets') }}">{{ $assetCounts[$department->id] ?? 0 }}</td>
                                    <td class="location-actions-cell"><div class="location-actions">
                                        <details>
                                            <summary>{{ trans('hams/departments.edit') }}</summary>
                                            <form method="post" action="{{ route('hams.departments.update', $department->id) }}" class="inline-fields">
                                                @csrf @method('PATCH')
                                                <label>{{ trans('hams/departments.name') }}<input name="name" required maxlength="100" value="{{ $department->name }}"></label>
                                                <small>{{ trans('hams/departments.code_locked') }}</small>
                                                <button class="button primary">{{ trans('hams/departments.save') }}</button>
                                            </form>
                                        </details>
                                        <details>
                                            <summary>{{ trans('hams/departments.'.($department->hams_active ? 'deactivate' : 'reactivate')) }}</summary>
                                            <form method="post" action="{{ route('hams.departments.active', $department->id) }}" class="inline-fields">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="active" value="{{ $department->hams_active ? 0 : 1 }}">
                                                @if ($department->hams_active)<p>{{ trans('hams/departments.deactivate_hint') }}</p>@endif
                                                <button class="button {{ $department->hams_active ? 'danger' : 'primary' }}">{{ trans('hams/departments.'.($department->hams_active ? 'deactivate' : 'reactivate')) }}</button>
                                            </form>
                                        </details>
                                    </div></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>

                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/departments.add') }}</h2></header>
                    <form method="post" action="{{ route('hams.departments.store') }}" class="property-fields" data-department-form
                        data-starter="{{ json_encode(\App\Http\Controllers\HamsDepartmentController::STARTER) }}">
                        @csrf
                        <label>{{ trans('hams/departments.name') }}
                            <input name="name" required maxlength="100" value="{{ $addSent && is_string(old('name')) ? old('name') : '' }}" data-department-name @if ($addSent && $errors->has('name')) aria-invalid="true" @endif>
                            <small>{{ trans('hams/departments.name_hint') }}</small>
                            @if ($addSent && $errors->has('name'))<span class="error">{{ $errors->first('name') }}</span>@endif
                        </label>
                        <label>{{ trans('hams/departments.code') }}
                            <input name="code" required minlength="2" maxlength="4" pattern="[A-Za-z]{2,4}" autocomplete="off" data-department-code value="{{ is_string(old('code')) ? old('code') : '' }}" @error('code') aria-invalid="true" @enderror>
                            <small>{{ trans('hams/departments.code_hint') }}</small>
                            @error('code')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <button class="button primary">{{ trans('hams/departments.add') }}</button>
                    </form>
                </section>
            </div>
        </main>
@stop
