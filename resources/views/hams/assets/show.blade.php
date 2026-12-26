@extends('hams.assets.layout')
@include('hams.assets.heading')
@if ($canEdit && ! $asset->retired)
    @section('actions')
        <a class="button" href="#move"><i class="fas fa-exchange-alt" aria-hidden="true"></i>{{ trans('hams/assets.move_short') }}</a>
        <a class="button primary" href="{{ route('hams.assets.edit', $asset->id) }}"><i class="fas fa-pen" aria-hidden="true"></i>{{ trans('hams/assets.edit') }}</a>
    @endsection
@endif
@section('crumbs')@if (auth()->user()->hamsRole() === 'property')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endif @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    @include('hams.assets.problem')
    @php
        $months = $asset->warranty_months !== null ? trans_choice('hams/assets.warranty_value', $asset->warranty_months, ['count' => $asset->warranty_months]) : null;
        $covered = $warrantyEnds && $warrantyEnds->toDateString() > \App\Helpers\HamsTime::today();
        $warranty = $months && $warrantyEnds
            ? trans($covered ? 'hams/assets.warranty_until' : 'hams/assets.warranty_ended', ['date' => \App\Helpers\HamsTime::day($warrantyEnds->toDateString())])
            : $months;
        $supportUrl = preg_match('#^https?://#i', (string) $asset->support_url) ? $asset->support_url : null;
        // Label => [value, its field on the Edit page]. Type, model and manufacturer come with the model, so they are never "missing".
        $facts = collect([
            trans('hams/assets.type') => [$asset->type, null],
            trans('hams/assets.model') => [$asset->model, null],
            trans('hams/assets.manufacturer') => [$asset->manufacturer, null],
            trans('hams/departments.department') => [$asset->department, 'department_id'],
            trans('hams/assets.serial') => [$asset->serial, 'serial'],
            trans('hams/assets.old_label') => [$asset->hams_old_label, 'old_label'],
            ...$specs->map(fn ($value) => [$value, 'specs'])->all(),
            trans('hams/assets.purchase_date') => [$asset->purchase_date ? \App\Helpers\HamsTime::day($asset->purchase_date) : null, 'purchase_date'],
            trans('hams/assets.cost') => [$asset->purchase_cost !== null ? trim(($snipeSettings->default_currency ?? '').' '.number_format((float) $asset->purchase_cost, 2)) : null, 'purchase_cost'],
            trans('hams/assets.supplier') => [$asset->supplier, 'supplier'],
            trans('hams/assets.order_number') => [$asset->order_number, 'order_number'],
            trans('hams/assets.warranty') => [$warranty, 'warranty_months'],
            trans('hams/assets.installed_on') => [$asset->hams_installed_on ? \App\Helpers\HamsTime::day($asset->hams_installed_on) : null, 'installed_on'],
            trans('hams/assets.notes') => [$asset->notes, 'notes'],
        ]);
        $known = $facts->map(fn ($fact) => $fact[0])->filter(fn ($value) => filled($value));
        $missing = $facts->filter(fn ($fact) => blank($fact[0]) && $fact[1])->map(fn ($fact) => $fact[1]);
    @endphp
    <div class="directory-grid">
        <div>
            <section class="panel">
                <header class="panel-head">
                    <h2>{{ trans('hams/assets.details') }}</h2>
                    <span class="details-status">{{ trans('hams/assets.status_is', ['status' => $asset->status]) }}</span>
                </header>
                {{-- Only what is known; what is missing is one line below instead of a grid of "Not recorded". --}}
                <dl class="asset-details">
                    @foreach ($known as $label => $value)
                        <div @class(['wide' => $label === trans('hams/assets.notes')])>
                            <dt>{{ $label }}</dt>
                            <dd><span>{{ $value }}</span>
                                @if ($label === trans('hams/assets.warranty') && $warrantyEnds)<small>{{ $months }}</small><span class="warranty-badge" data-covered="{{ $covered ? 'true' : 'false' }}">{{ trans($covered ? 'hams/assets.still_covered' : 'hams/assets.not_covered') }}</span>@endif
                                @if ($label === trans('hams/assets.manufacturer') && $supportUrl)<a href="{{ $supportUrl }}" target="_blank" rel="noopener noreferrer">{{ trans('hams/assets.support_site') }}</a>@endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
                @if ($missing->isNotEmpty())
                    <div class="details-missing">
                        <p><strong>{{ trans_choice('hams/assets.details_missing', $missing->count()) }}</strong> {{ $missing->keys()->implode(', ') }}</p>
                        @if ($canEdit && ! $asset->retired)<a class="button" href="{{ route('hams.assets.edit', $asset->id) }}#{{ $missing->first() }}">{{ trans('hams/assets.add_them') }}</a>@endif
                    </div>
                @endif
                <details class="details-more">
                    <summary>{{ trans('hams/assets.all_details') }}</summary>
                    <dl class="asset-details">
                        <div><dt>{{ trans('hams/assets.tag') }}</dt><dd><span class="asset-tag">{{ $asset->asset_tag }}</span>@if ($tagParts)<small>{{ trans('hams/departments.tag_parts', $tagParts) }}</small>@endif</dd></div>
                        <div><dt>{{ trans('hams/assets.asset') }}</dt><dd>{{ $asset->name ?: $asset->model }}</dd></div>
                        <div><dt>{{ trans('hams/assets.property') }}</dt><dd>{{ $property->name }}</dd></div>
                        <div><dt>{{ trans('hams/assets.location') }}</dt><dd>{{ $asset->room ? $asset->floor.' · '.$asset->room : trans('hams/assets.not_placed') }}@if ($asset->room && $asset->room_name !== $asset->room)<small>{{ $asset->room_name }}</small>@endif</dd></div>
                        <div><dt>{{ trans('hams/assets.created') }}</dt><dd>{{ \App\Helpers\HamsTime::dateTime($asset->created_at) }}</dd></div>
                        <div><dt>{{ trans('hams/assets.updated') }}</dt><dd>{{ \App\Helpers\HamsTime::dateTime($asset->updated_at) }}</dd></div>
                    </dl>
                </details>
                {{-- Edit and Move sit at the top of the page; retiring stays down here, away from everyday buttons. --}}
                @if ($canRetire && ! $asset->retired)
                    <div class="filter-actions pad">
                        @if ($canRetire)<a class="button danger" href="{{ route('hams.assets.retire.form', $asset->id) }}">{{ trans('hams/assets.retire') }}</a>@endif
                    </div>
                @endif
            </section>
        </div>

        <div>
            {{-- Photo and QR code side by side in one card. --}}
            <section class="panel asset-media">
                <div>
                    <h2 class="sr-only">{{ trans('hams/assets.photo') }}</h2>
                    @if ($photo)
                        <img class="asset-media-photo" src="{{ $photo }}" alt="{{ trans('hams/assets.photo_alt', ['tag' => $asset->asset_tag]) }}">
                    @else
                        <span class="asset-media-empty" aria-hidden="true"><i class="fas fa-camera"></i></span>
                        <p>{{ trans('hams/assets.no_photo') }}</p>
                        @if ($canEdit && ! $asset->retired)<a class="button" href="{{ route('hams.assets.edit', $asset->id) }}#photo">{{ trans('hams/assets.add_photo') }}</a>@endif
                    @endif
                </div>
                @if (($snipeSettings->label2_2d_type ?? 'none') !== 'none')
                    <div>
                        <h2 class="sr-only">{{ trans('hams/assets.qr_code') }}</h2>
                        <img src="{{ route('hams.assets.qr', $asset->id) }}" alt="{{ trans('hams/assets.qr_alt', ['tag' => $asset->asset_tag]) }}" width="120" height="120">
                        <p>{{ trans('hams/assets.qr_hint') }}</p>
                        @if ($canEdit)<a class="button" href="{{ route('hams.assets.label', $asset->id) }}" target="_blank" rel="noopener"><i class="fas fa-print" aria-hidden="true"></i>{{ trans('hams/assets.print_label') }}</a>@endif
                    </div>
                @endif
            </section>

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
                        <p>{{ trans('hams/assets.reinstate_intro', ['status' => $returnsTo?->name ?? '—']) }}</p>
                        @include('hams.assets.room-picker', ['current' => null])
                        <label>{{ trans('hams/assets.reason') }}<textarea name="reason" required maxlength="500" rows="2">{{ (is_string(old('reason')) ? old('reason') : '') }}</textarea></label>
                        <button class="button primary">{{ trans('hams/assets.reinstate') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
@stop
