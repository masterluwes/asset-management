{{--
    TI2-181: category first, then a model of that category (public/hams/asset-form.js filters the list), then the model's
    spec fields from its Snipe-IT custom fieldset. $current is the asset when editing; $specValues its saved values.
--}}
@php
    $chosenModel = (int) (is_scalar(old('model_id')) ? old('model_id') : ($current->model_id ?? 0));
    $chosenCategory = (int) (is_scalar(old('category_id')) ? old('category_id') : ($current->category_id ?? $models->firstWhere('id', $chosenModel)?->category_id ?? 0));
    $chosenFieldset = (int) ($models->firstWhere('id', $chosenModel)?->fieldset_id ?? 0);
    $specValues ??= [];
@endphp
<label>{{ trans('hams/assets.category') }}
    <select name="category_id" required data-category-picker @error('category_id') aria-invalid="true" @enderror>
        <option value="">{{ trans('hams/assets.choose_category') }}</option>
        @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected($chosenCategory === (int) $category->id)>{{ $category->name }}</option>
        @endforeach
    </select>
    @error('category_id')<span class="error">{{ $message }}</span>@enderror
</label>
<label>{{ trans('hams/assets.model') }}
    <select name="model_id" required data-model-picker @error('model_id') aria-invalid="true" @enderror>
        <option value="">{{ trans('hams/assets.choose_model') }}</option>
        @foreach ($models as $choice)
            <option value="{{ $choice->id }}" data-category="{{ $choice->category_id }}" data-fieldset="{{ $choice->fieldset_id }}" data-type-code="{{ $choice->type_code }}" @selected($chosenModel === (int) $choice->id)>{{ $choice->name }}{{ $choice->maker ? ' · '.$choice->maker : '' }}{{ $choice->type_code ? '' : ' ('.trans('hams/departments.types.no_code').')' }}</option>
        @endforeach
    </select>
    @error('model_id')<span class="error">{{ $message }}</span>@enderror
    @if (! isset($current))<small><a href="{{ route('hams.assets.request-model') }}">{{ trans('hams/assets.request_model_link') }}</a></small>@endif
</label>
@if (collect($specSets)->contains(fn ($fields) => $fields->isNotEmpty()))<noscript><small>{{ trans('hams/assets.specs_need_js') }}</small></noscript>@endif
@foreach ($specSets as $fieldset => $fields)
    @continue($fields->isEmpty())
    <div class="formgrid" data-spec-fields="{{ $fieldset }}" @if ($fieldset !== $chosenFieldset) hidden @else id="specs" @endif>
        @foreach ($fields as $field)
            @php
                $column = $field->db_column;
                $saved = old($column, $specValues[$column] ?? null);
                $off = $fieldset !== $chosenFieldset;
            @endphp
            @if (in_array($field->element, ['checkbox', 'radio'], true))
                <fieldset class="room-choices" @error($column) aria-invalid="true" @enderror>
                    <legend>{{ $field->name }}@if ($field->pivot->required) *@endif</legend>
                    @php $picked = is_array($saved) ? $saved : array_map('trim', explode(',', (string) $saved)); @endphp
                    @foreach (collect($field->formatFieldValuesAsArray())->except('') as $option => $label)
                        <label class="room-choice"><input type="{{ $field->element }}" name="{{ $column }}{{ $field->element === 'checkbox' ? '[]' : '' }}" value="{{ $option }}" @checked(in_array((string) $option, $picked, true)) @disabled($off)> <span>{{ $label }}</span></label>
                    @endforeach
                    @if ($field->help_text)<small>{{ $field->help_text }}</small>@endif
                    @error($column)<span class="error">{{ $message }}</span>@enderror
                </fieldset>
            @else
                <label>{{ $field->name }}
                    @if ($field->element === 'listbox')
                        <select name="{{ $column }}" @required($field->pivot->required && ! $off) @disabled($off) @error($column) aria-invalid="true" @enderror>
                            <option value=""></option>
                            @foreach (collect($field->formatFieldValuesAsArray())->except('') as $option => $label)
                                <option value="{{ $option }}" @selected((string) $saved === (string) $option)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @elseif (in_array($field->element, ['textarea', 'markdown-textarea'], true))
                        <textarea name="{{ $column }}" rows="2" @required($field->pivot->required && ! $off) @disabled($off) @error($column) aria-invalid="true" @enderror>{{ is_string($saved) ? $saved : '' }}</textarea>
                    @else
                        <input name="{{ $column }}" type="{{ ['date_picker' => 'date', 'datetime_picker' => 'datetime-local'][$field->element] ?? 'text' }}" value="{{ is_scalar($saved) ? $saved : '' }}" @required($field->pivot->required && ! $off) @disabled($off) @error($column) aria-invalid="true" @enderror>
                    @endif
                    @if ($field->help_text)<small>{{ $field->help_text }}</small>@endif
                    @error($column)<span class="error">{{ $message }}</span>@enderror
                </label>
            @endif
        @endforeach
    </div>
@endforeach
