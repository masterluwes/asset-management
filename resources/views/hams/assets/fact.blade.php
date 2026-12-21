{{-- One row of the asset's details: the value, or "Not recorded" with an "Add it" link to the Edit field for people who may edit. --}}
<div>
    <dt>{{ $label }}</dt>
    <dd>
        @if (filled($value))
            {{ $value }}
        @else
            <span class="not-recorded">{{ trans('hams/assets.not_recorded') }}</span>
            @if (($field ?? null) && $canEdit && ! $asset->retired)
                <a href="{{ route('hams.assets.edit', $asset->id) }}#{{ $field }}">{{ trans('hams/assets.add_it') }}</a>
            @endif
        @endif
    </dd>
</div>
