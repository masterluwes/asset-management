{{-- Department of the asset (TI2-180): only the property's own departments are offered. --}}
<label>{{ trans('hams/departments.department') }}
    <select name="department_id" @error('department_id') aria-invalid="true" @enderror>
        <option value="">{{ trans('hams/departments.no_department') }}</option>
        @foreach ($departments as $department)
            <option value="{{ $department->id }}" @selected((int) old('department_id', $current ?? null) === (int) $department->id)>{{ $department->name }} ({{ $department->hams_code }}){{ $department->hams_active ? '' : ' · '.trans('hams/departments.inactive') }}</option>
        @endforeach
    </select>
    @error('department_id')<span class="error">{{ $message }}</span>@enderror
</label>
