@props(['search'])
{{-- Finds people by name or work email on the Users and User access pages (TI2-190). --}}
<label>{{ trans('hams.find_person') }}
    <input type="search" name="q" value="{{ $search }}" maxlength="100">
    <small class="hint">{{ trans('hams.search_hint') }}</small>
</label>
