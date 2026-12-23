@extends('hams.assets.layout')
{{-- The name people recognise first, with the tag, room and status under it. --}}
@section('title', $asset->name ?: $asset->model)
@section('subtitle')
    <span class="asset-tag">{{ $asset->asset_tag }}</span>
    <span>{{ $asset->room ? (ctype_digit((string) $asset->floor) ? trans('hams/assets.floor_label', ['floor' => $asset->floor]) : $asset->floor).' · '.trans('hams/assets.room_label', ['room' => $asset->room]) : trans('hams/assets.not_placed') }}</span>
    <span class="inventory-condition" data-working="{{ $asset->retired ? 'false' : 'true' }}" @if ($tone = ['defective' => 'danger', 'for repair' => 'warning'][mb_strtolower(trim((string) $asset->status))] ?? null) data-tone="{{ $tone }}" @endif>{{ $asset->status }}</span>
@endsection
@if ($canEdit && ! $asset->retired)
    @section('actions')
        <a class="button primary" href="{{ route('hams.assets.edit', $asset->id) }}">{{ trans('hams/assets.edit') }}</a>
        <a class="button" href="#move">{{ trans('hams/assets.move_short') }}</a>
    @endsection
@endif
@section('crumbs')@if (auth()->user()->hamsRole() === 'property')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endif @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    @php
        $months = $asset->warranty_months !== null ? trans_choice('hams/assets.warranty_value', $asset->warranty_months, ['count' => $asset->warranty_months]) : null;
        $warranty = $months && $warrantyEnds
            ? trans($warrantyEnds->toDateString() <= \App\Helpers\HamsTime::today() ? 'hams/assets.warranty_ended' : 'hams/assets.warranty_ends', ['months' => $months, 'date' => \App\Helpers\HamsTime::day($warrantyEnds->toDateString())])
            : $months;
        $supportUrl = preg_match('#^https?://#i', (string) $asset->support_url) ? $asset->support_url : null;
    @endphp
    <div class="directory-grid">
        <div>
            <section class="panel">
                <header class="panel-head">
                    <h2>{{ trans('hams/assets.details') }}</h2>
                </header>
                <dl class="facts asset-facts">
                    <div><dt>{{ trans('hams/assets.tag') }}</dt><dd><span class="asset-tag">{{ $asset->asset_tag }}</span>@if ($tagParts)<small class="room-name">{{ trans('hams/departments.tag_parts', $tagParts) }}</small>@endif</dd></div>
                    <div><dt>{{ trans('hams/assets.property') }}</dt><dd>{{ $property->name }}</dd></div>
                    <div><dt>{{ trans('hams/assets.asset') }}</dt><dd>{{ $asset->name ?: $asset->model }}</dd></div>
                    @include('hams.assets.fact', ['label' => trans('hams/assets.serial'), 'value' => $asset->serial, 'field' => 'serial'])
                    <div><dt>{{ trans('hams/assets.type') }}</dt><dd>{{ $asset->type }}</dd></div>
                    <div><dt>{{ trans('hams/assets.model') }}</dt><dd>{{ $asset->model }}</dd></div>
                    <div>
                        <dt>{{ trans('hams/assets.manufacturer') }}</dt>
                        <dd>
                            @if ($asset->manufacturer){{ $asset->manufacturer }}@else<span class="not-recorded">{{ trans('hams/assets.not_recorded') }}</span>@endif
                            @if ($supportUrl)<small class="room-name"><a href="{{ $supportUrl }}" target="_blank" rel="noopener noreferrer">{{ trans('hams/assets.support_site') }}</a></small>@endif
                        </dd>
                    </div>
                    {{-- Wesley's department row (TI2-181). --}}
                    @include('hams.assets.department-row', ['department' => $asset->department])
                    <div><dt>{{ trans('hams/assets.location') }}</dt><dd>{{ $asset->room ? $asset->floor.' · '.$asset->room : trans('hams/assets.not_placed') }}@if ($asset->room && $asset->room_name !== $asset->room)<small class="room-name">{{ $asset->room_name }}</small>@endif</dd></div>
                    @include('hams.assets.fact', ['label' => trans('hams/assets.old_label'), 'value' => $asset->hams_old_label, 'field' => 'old_label'])
                    @foreach ($specs as $specName => $specValue)
                        <div><dt>{{ $specName }}</dt><dd>{{ ($specValue ?? '') !== '' ? $specValue : '—' }}</dd></div>
                    @endforeach
                    @include('hams.assets.fact', ['label' => trans('hams/assets.notes'), 'value' => $asset->notes, 'field' => 'notes'])
                </dl>
                <h3 class="pad facts-heading">{{ trans('hams/assets.purchase') }}</h3>
                <dl class="facts asset-facts">
                    @include('hams.assets.fact', ['label' => trans('hams/assets.purchase_date'), 'value' => $asset->purchase_date ? \App\Helpers\HamsTime::day($asset->purchase_date) : null, 'field' => 'purchase_date'])
                    @include('hams.assets.fact', ['label' => trans('hams/assets.cost'), 'field' => 'purchase_cost',
                        'value' => $asset->purchase_cost !== null ? trim(($snipeSettings->default_currency ?? '').' '.number_format((float) $asset->purchase_cost, 2)) : null])
                    @include('hams.assets.fact', ['label' => trans('hams/assets.supplier'), 'value' => $asset->supplier, 'field' => 'supplier'])
                    @include('hams.assets.fact', ['label' => trans('hams/assets.order_number'), 'value' => $asset->order_number, 'field' => 'order_number'])
                    @include('hams.assets.fact', ['label' => trans('hams/assets.warranty'), 'value' => $warranty, 'field' => 'warranty_months'])
                    @include('hams.assets.fact', ['label' => trans('hams/assets.installed_on'), 'value' => $asset->hams_installed_on ? \App\Helpers\HamsTime::day($asset->hams_installed_on) : null, 'field' => 'installed_on'])
                    <div><dt>{{ trans('hams/assets.created') }}</dt><dd>{{ \App\Helpers\HamsTime::dateTime($asset->created_at) }}</dd></div>
                    <div><dt>{{ trans('hams/assets.updated') }}</dt><dd>{{ \App\Helpers\HamsTime::dateTime($asset->updated_at) }}</dd></div>
                </dl>
                {{-- Edit and Move sit at the top of the page; retiring stays down here, away from everyday buttons. --}}
                @if ($canRetire && ! $asset->retired)
                    <div class="filter-actions pad">
                        @if ($canRetire)<a class="button danger" href="{{ route('hams.assets.retire.form', $asset->id) }}">{{ trans('hams/assets.retire') }}</a>@endif
                    </div>
                @endif
            </section>
        </div>

        <div>
            <section class="panel">
                <header class="panel-head"><h2>{{ trans('hams/assets.photo') }}</h2></header>
                <div class="pad asset-photo">
                    @if ($photo)
                        <img src="{{ $photo }}" alt="{{ trans('hams/assets.photo_alt', ['tag' => $asset->asset_tag]) }}">
                    @else
                        <p><span class="not-recorded">{{ trans('hams/assets.no_photo') }}</span>
                            @if ($canEdit && ! $asset->retired)<a href="{{ route('hams.assets.edit', $asset->id) }}#photo">{{ trans('hams/assets.add_it') }}</a>@endif</p>
                    @endif
                </div>
            </section>

            @if (($snipeSettings->label2_2d_type ?? 'none') !== 'none')
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/assets.qr_code') }}</h2></header>
                    <div class="pad asset-qr">
                        <img src="{{ route('hams.assets.qr', $asset->id) }}" alt="{{ trans('hams/assets.qr_alt', ['tag' => $asset->asset_tag]) }}" width="160" height="160">
                        <p>{{ trans('hams/assets.qr_hint') }}</p>
                        @if ($canEdit)<a class="button" href="{{ route('hams.assets.label', $asset->id) }}" target="_blank" rel="noopener">{{ trans('hams/assets.print_label') }}</a>@endif
                    </div>
                </section>
            @endif

            @if ($canEdit && ! $asset->retired)
                <section class="panel" id="move" tabindex="-1">
                    <header class="panel-head"><h2>{{ trans('hams/assets.move') }}</h2></header>
                    <form method="post" action="{{ route('hams.assets.move', $asset->id) }}" class="property-fields">
                        @csrf
                        <input type="hidden" name="version" value="{{ $version }}">
                        @include('hams.assets.room-picker', ['current' => $asset->location_id])
                        <label>{{ trans('hams/assets.reason_optional') }}<textarea name="reason" maxlength="500" rows="2">{{ (is_string(old('reason')) ? old('reason') : '') }}</textarea></label>
                        <button class="button primary">{{ trans('hams/assets.move_submit') }}</button>
                    </form>
                </section>
            @elseif ($asset->retired && $canRetire)
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/assets.reinstate') }}</h2></header>
                    <form method="post" action="{{ route('hams.assets.reinstate', $asset->id) }}" class="property-fields">
                        @csrf
                        <input type="hidden" name="version" value="{{ $version }}">
                        <p>{{ trans('hams/assets.reinstate_intro') }}</p>
                        @include('hams.assets.room-picker', ['current' => null])
                        <label>{{ trans('hams/assets.reason') }}<textarea name="reason" required maxlength="500" rows="2">{{ (is_string(old('reason')) ? old('reason') : '') }}</textarea></label>
                        <button class="button primary">{{ trans('hams/assets.reinstate') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
@stop
