@extends('hams.shell')
@section('title', trans('hams/departments.title'))
@push('head')<script defer src="{{ asset('hams/departments.js') }}"></script>@endpush
@section('shell')
        <main id="main" class="property-main">
            @include('hams.partials.setup-steps', ['step' => 'departments'])
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @php($addSent = array_key_exists('code', session()->getOldInput())) {{-- only the Add form sends a code --}}
            @php($renamed = (int) (is_scalar(old('renaming')) ? old('renaming') : 0))
            @include('hams.partials.top-error', ['beside' => $addSent ? ['name', 'code'] : ($renamed ? ['name'] : [])])
            <div class="page-head">
                <h1>{{ trans('hams/departments.title') }}</h1>
                <div class="page-actions"><button type="button" class="button @if ($departments->isNotEmpty()) primary @endif" data-opens="add-department"><i class="fas fa-plus" aria-hidden="true"></i>{{ trans('hams/departments.add') }}</button></div>
            </div>
            <p class="location-intro">{{ trans('hams/departments.intro', ['property' => $property->name]) }}</p>

            <section class="panel">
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
                    <table class="sample-table wide-table">
                        <thead><tr>
                            <th>{{ trans('hams/departments.name') }}</th><th>{{ trans('hams/departments.code') }}</th>
                            <th>{{ trans('hams/departments.status') }}</th><th>{{ trans('hams/departments.assets') }}</th>
                            <th class="actions-cell">{{ trans('hams/locations.actions') }}</th>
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
                                <td class="actions-cell"><div class="row-actions">
                                    <button type="button" class="button small" data-opens="rename-{{ $department->id }}"><i class="fas fa-pen" aria-hidden="true"></i>{{ trans('hams/departments.edit') }}<span class="sr-only"> {{ $department->name }}</span></button>
                                    @if ($department->hams_active)
                                        <button type="button" class="button small danger" data-opens="active-{{ $department->id }}"><i class="fas fa-ban" aria-hidden="true"></i>{{ trans('hams/departments.deactivate') }}<span class="sr-only"> {{ $department->name }}</span></button>
                                    @else
                                        <button type="button" class="button small" data-opens="active-{{ $department->id }}"><i class="fas fa-undo" aria-hidden="true"></i>{{ trans('hams/departments.reactivate') }}<span class="sr-only"> {{ $department->name }}</span></button>
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <x-hams-dialog id="add-department" :title="trans('hams/departments.add')" :open="$addSent && $errors->any()">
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
                        <x-hams-dialog-buttons :label="trans('hams/departments.add')" />
                    </form>
            </x-hams-dialog>
            @foreach ($departments as $department)
                @php($renameSent = $renamed === $department->id && $errors->has('name'))
                <x-hams-dialog id="rename-{{ $department->id }}" :title="trans('hams/departments.rename_title', ['name' => $department->name])" :open="$renameSent">
                    <form method="post" action="{{ route('hams.departments.update', $department->id) }}" class="property-fields">
                        @csrf @method('PATCH')
                        <input type="hidden" name="renaming" value="{{ $department->id }}">
                        <label>{{ trans('hams/departments.name') }}<input name="name" required maxlength="100" value="{{ $renameSent && is_string(old('name')) ? old('name') : $department->name }}" @if ($renameSent) aria-invalid="true" @endif>
                            <small>{{ trans('hams/departments.code_locked') }}</small>
                            @if ($renameSent)<span class="error">{{ $errors->first('name') }}</span>@endif</label>
                        <x-hams-dialog-buttons :label="trans('hams/departments.save')" />
                    </form>
                </x-hams-dialog>
                @php($switch = $department->hams_active ? 'deactivate' : 'reactivate')
                <x-hams-dialog id="active-{{ $department->id }}" :title="trans('hams/departments.'.$switch).' '.$department->name">
                    <form method="post" action="{{ route('hams.departments.active', $department->id) }}" class="property-fields">
                        @csrf @method('PATCH')
                        <input type="hidden" name="active" value="{{ $department->hams_active ? 0 : 1 }}">
                        <p>{{ trans('hams/departments.'.$switch.'_hint') }}</p>
                        <x-hams-dialog-buttons :label="trans('hams/departments.'.$switch)" :danger="(bool) $department->hams_active" />
                    </form>
                </x-hams-dialog>
            @endforeach
        </main>
@stop
