<section class="panel" id="create">
    <header class="panel-head"><h2>{{ isset($hotel) ? 'Edit property' : 'Add property' }}</h2></header>
    <div class="property-fields property-picker">
        <label>Property
            <select data-property-picker aria-describedby="property-picker-help">
                <option value="{{ route('hams.properties.index') }}#create">New property</option>
                @foreach ($choices as $choice)
                    <option value="{{ route('hams.properties.show', $choice->id) }}#create" @selected((int) ($hotel->id ?? 0) === (int) $choice->id)>{{ $choice->name }} ({{ $choice->property_code }})</option>
                @endforeach
            </select>
            <small id="property-picker-help">Choose a property to edit it, or New property to add one.</small>
        </label>
    </div>
    <form class="property-fields" method="post" action="{{ isset($hotel) ? route('hams.properties.update', $hotel->id) : route('hams.properties.store') }}">
        @csrf
        @isset($hotel) @method('PATCH') @endisset
        <label>Property name
            <input name="name" required maxlength="191" value="{{ (is_string(old('name')) ? old('name') : $hotel->name ?? '') }}" @error('name') aria-invalid="true" @enderror>
            @error('name')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>Code
            <input name="code" required value="{{ ($hotel->property_code_locked ?? false) ? $hotel->property_code : (is_string(old('code')) ? old('code') : $hotel->property_code ?? '') }}" @readonly($hotel->property_code_locked ?? false) @error('code') aria-invalid="true" @enderror>
            <small>{{ ($hotel->property_code_locked ?? false) ? 'Locked after the first user or asset.' : '2 to 10 letters, numbers or hyphens. Example: MNL-01' }}</small>
            @error('code')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label>Status
            <select name="status">
                <option value="active">Active</option>
                <option value="inactive" @selected(old('status', ($hotel->property_active ?? true) ? 'active' : 'inactive') === 'inactive')>Inactive</option>
            </select>
        </label>
        @if ($hotel->property_active ?? true)
            <fieldset id="switch-off">
                <legend>Pause access for all property users</legend>
                <label>Type {{ $hotel->property_code ?? 'the property code' }} to confirm<input name="confirmation" autocomplete="off"></label>
                @error('confirmation')<span class="error">{{ $message }}</span>@enderror
                <label>Reason for switching off<textarea name="reason" maxlength="1000">{{ (is_string(old('reason')) ? old('reason') : '') }}</textarea></label>
                @error('reason')<span class="error">{{ $message }}</span>@enderror
            </fieldset>
        @endif
        <button class="button primary">{{ isset($hotel) ? 'Save changes' : 'Create property' }}</button>
    </form>
</section>
