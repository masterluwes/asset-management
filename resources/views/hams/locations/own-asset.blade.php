{{-- "Add your own asset": an asset type only this property has. public/hams/rooms.js offers a name that is already listed. --}}
@php($sent = $errors->hasAny(['own_name', 'own_area', 'own_department', 'own_code']))
<x-hams-dialog id="own-asset" :title="trans('hams/rooms.own_add')" :open="$sent">
    <form method="post" action="{{ route('hams.locations.asset-list.store') }}" class="property-fields" data-own-asset data-types="{{ json_encode($typeNames->values()) }}" data-mean="{{ trans('hams/rooms.own_mean') }}">
        @csrf
        <p>{{ trans('hams/rooms.own_intro') }}</p>
        <label>{{ trans('hams/rooms.own_name') }}
            <input name="own_name" required maxlength="100" autocomplete="off" value="{{ is_string(old('own_name')) ? old('own_name') : '' }}" @error('own_name') aria-invalid="true" @enderror>
            <small>{{ trans('hams/rooms.own_name_hint') }}</small>
            @error('own_name')<span class="error">{{ $message }}</span>@enderror
        </label>
        <p class="own-mean" data-mean-text role="status" hidden></p>
        <div class="formgrid">
            <label>{{ trans('hams/rooms.own_area') }}
                <select name="own_area" @error('own_area') aria-invalid="true" @enderror>
                    @foreach (\App\Helpers\HamsRoomTypes::AREAS as $area)<option value="{{ $area }}" @selected(old('own_area') === $area)>{{ trans('hams/room-classes.areas.'.$area) }}</option>@endforeach
                    <option value="" @selected($sent && old('own_area') === null)>{{ trans('hams/rooms.own_no_area') }}</option>
                </select>
                @error('own_area')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label>{{ trans('hams/rooms.own_department') }}
                <select name="own_department" required @error('own_department') aria-invalid="true" @enderror>
                    <option value="">{{ trans('hams/rooms.list_choose') }}</option>
                    @foreach ($departments as $department)<option value="{{ $department->id }}" data-code="{{ $department->hams_code }}" @selected((string) old('own_department') === (string) $department->id)>{{ $department->name }}</option>@endforeach
                </select>
                @error('own_department')<span class="error">{{ $message }}</span>@enderror
            </label>
        </div>
        <label>{{ trans('hams/rooms.own_code') }}
            <input name="own_code" required maxlength="4" pattern="[A-Za-z]{2,4}" title="{{ trans('hams/departments.code_format') }}" autocomplete="off" autocapitalize="characters" value="{{ is_string(old('own_code')) ? old('own_code') : '' }}" @error('own_code') aria-invalid="true" @enderror>
            <small data-example="{{ trans('hams/rooms.own_code_hint') }}" data-property="{{ $property->property_code }}">{{ trans('hams/rooms.own_code_hint', ['example' => $property->property_code.'-ENG-JAC-0001']) }}</small>
            @error('own_code')<span class="error">{{ $message }}</span>@enderror
        </label>
        <x-hams-dialog-buttons :label="trans('hams/rooms.own_add')" />
    </form>
</x-hams-dialog>
