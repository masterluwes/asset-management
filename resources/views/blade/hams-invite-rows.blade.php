@props(['roles' => [], 'properties' => null, 'propertyRequired' => true, 'departments' => null, 'noDepartment' => '', 'departmentHint' => ''])
{{--
    One row per person on an invite form (TI2-175). After a send, only the people who were not invited come back,
    each with the reason next to the field. Without JavaScript the form still invites one person; invite-rows.js
    adds and removes rows and keeps the send button's count.
    $roles: value => label for the role dropdown, or empty for none. $properties: companies for the property dropdown, or null for none.
    $departments: id, name and optional property name of each department for the department dropdown (TI2-177), or null for none.
--}}
@php
    $people = array_filter((array) old('people', [[]]), 'is_array') ?: [[]];
    // Refill only plain text: a crafted request can send any field as a list.
    $text = fn (array $person, string $field) => is_string($person[$field] ?? null) ? $person[$field] : '';
@endphp
<div class="invite-rows" data-invite-rows data-max="{{ \App\Http\Requests\InvitePeopleRequest::MAX_PEOPLE }}"
     data-person="{{ trans('hams.person_number', ['number' => '#']) }}"
     data-send-one="{{ trans('hams.send_invite') }}" data-send-many="{{ trans('hams.send_invites', ['count' => '#']) }}">
    @foreach ($people as $row => $person)
        <fieldset class="invite-row" data-invite-row>
            <legend>{{ trans('hams.person_number', ['number' => $loop->iteration]) }}</legend>
            <div class="formgrid">
                <label>{{ trans('hams.first_name') }}
                    <input type="text" name="people[{{ $row }}][first_name]" value="{{ $text($person, 'first_name') }}" required maxlength="191">
                    @error("people.$row.first_name")<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams.last_name') }}
                    <input type="text" name="people[{{ $row }}][last_name]" value="{{ $text($person, 'last_name') }}" maxlength="191">
                    @error("people.$row.last_name")<span class="error">{{ $message }}</span>@enderror
                </label>
                <label>{{ trans('hams.email') }}
                    <input type="email" name="people[{{ $row }}][email]" value="{{ $text($person, 'email') }}" required maxlength="191" autocomplete="off">
                    <small class="hint">{{ trans('hams.email_hint') }}</small>
                    @error("people.$row.email")<span class="error">{{ $message }}</span>@enderror
                </label>
                @if ($roles)
                    <label>{{ trans('hams.role') }}
                        <select name="people[{{ $row }}][role]" required>
                            @foreach ($roles as $value => $label)
                                <option value="{{ $value }}" @selected($text($person, 'role') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error("people.$row.role")<span class="error">{{ $message }}</span>@enderror
                    </label>
                @endif
                @if ($properties !== null)
                    <label>{{ trans('hams.property') }}
                        <select name="people[{{ $row }}][company_id]" @required($propertyRequired)>
                            <option value="">{{ trans('hams.choose_property') }}</option>
                            @foreach ($properties as $company)
                                <option value="{{ $company->id }}" @selected($text($person, 'company_id') === (string) $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                        @error("people.$row.company_id")<span class="error">{{ $message }}</span>@enderror
                    </label>
                @endif
                @if ($departments !== null)
                    <label>{{ trans('hams.department') }}
                        <select name="people[{{ $row }}][department_id]">
                            <option value="">{{ $noDepartment }}</option>
                            @foreach ($departments->groupBy(fn ($department) => $department->property ?? '') as $group => $list)
                                @if ($group !== '')<optgroup label="{{ $group }}">@endif
                                @foreach ($list as $department)
                                    <option value="{{ $department->id }}" @selected($text($person, 'department_id') === (string) $department->id)>{{ $department->name }}</option>
                                @endforeach
                                @if ($group !== '')</optgroup>@endif
                            @endforeach
                        </select>
                        <small class="hint">{{ $departmentHint }}</small>
                        @error("people.$row.department_id")<span class="error">{{ $message }}</span>@enderror
                    </label>
                @endif
            </div>
            <button type="button" class="button" data-remove-row hidden>
                <i class="fas fa-times" aria-hidden="true"></i> {{ trans('hams.remove_person') }}
            </button>
        </fieldset>
    @endforeach
</div>
<button type="button" class="button" data-add-row hidden>
    <i class="fas fa-plus" aria-hidden="true"></i> {{ trans('hams.add_person') }}
</button>
@push('head')<script defer src="{{ asset('hams/invite-rows.js') }}"></script>@endpush
