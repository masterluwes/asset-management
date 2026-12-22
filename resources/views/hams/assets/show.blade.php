@extends('hams.assets.layout')
@section('title', $asset->asset_tag)
@section('crumbs')@if (auth()->user()->hamsRole() === 'property')<a href="{{ route('hams.assets.index') }}">{{ trans('hams/assets.title') }}</a> / @endif @endsection
@section('page')
    @include('hams.assets.tabs', ['assetId' => $asset->id])
    @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
    <div class="directory-grid">
        <div>
            <section class="panel">
                <header class="panel-head">
                    <h2>{{ trans('hams/assets.details') }}</h2>
                    <span class="inventory-condition" data-working="{{ $asset->retired ? 'false' : 'true' }}">{{ $asset->status }}</span>
                </header>
                <dl class="facts asset-facts">
                    <div><dt>{{ trans('hams/assets.tag') }}</dt><dd>{{ $asset->asset_tag }}@if ($tagParts)<small class="room-name">{{ trans('hams/departments.tag_parts', $tagParts) }}</small>@endif</dd></div>
                    <div><dt>{{ trans('hams/assets.asset') }}</dt><dd>{{ $asset->name ?: $asset->model }}</dd></div>
                    <div><dt>{{ trans('hams/assets.model') }}</dt><dd>{{ $asset->model }}</dd></div>
                    <div><dt>{{ trans('hams/assets.type') }}</dt><dd>{{ $asset->type }}</dd></div>
                    @include('hams.assets.department-row', ['department' => $asset->department])
                    <div><dt>{{ trans('hams/assets.location') }}</dt><dd>{{ $asset->room ? $asset->floor.' · '.$asset->room : trans('hams/assets.not_placed') }}@if ($asset->room && $asset->room_name !== $asset->room)<small class="room-name">{{ $asset->room_name }}</small>@endif</dd></div>
                    <div><dt>{{ trans('hams/assets.serial') }}</dt><dd>{{ $asset->serial ?: '—' }}</dd></div>
                    <div><dt>{{ trans('hams/assets.old_label') }}</dt><dd>{{ $asset->hams_old_label ?: '—' }}</dd></div>
                    @foreach ($specs as $specName => $specValue)
                        <div><dt>{{ $specName }}</dt><dd>{{ ($specValue ?? '') !== '' ? $specValue : '—' }}</dd></div>
                    @endforeach
                    <div><dt>{{ trans('hams/assets.purchase_date') }}</dt><dd>{{ $asset->purchase_date ? substr($asset->purchase_date, 0, 10) : '—' }}</dd></div>
                    <div><dt>{{ trans('hams/assets.cost') }}</dt><dd>{{ $asset->purchase_cost !== null ? $snipeSettings->default_currency.' '.number_format((float) $asset->purchase_cost, 2) : '—' }}</dd></div>
                    <div><dt>{{ trans('hams/assets.supplier') }}</dt><dd>{{ $asset->supplier ?: '—' }}</dd></div>
                    <div><dt>{{ trans('hams/assets.warranty') }}</dt><dd>{{ $asset->warranty_months !== null ? trans_choice('hams/assets.warranty_value', $asset->warranty_months, ['count' => $asset->warranty_months]) : '—' }}</dd></div>
                    <div><dt>{{ trans('hams/assets.order_number') }}</dt><dd>{{ $asset->order_number ?: '—' }}</dd></div>
                    <div><dt>{{ trans('hams/assets.installed_on') }}</dt><dd>{{ $asset->hams_installed_on ? substr($asset->hams_installed_on, 0, 10) : '—' }}</dd></div>
                    <div><dt>{{ trans('hams/assets.notes') }}</dt><dd>{{ $asset->notes ?: '—' }}</dd></div>
                    @if ($asset->image)
                        <div><dt>{{ trans('hams/assets.photo') }}</dt><dd><img src="{{ Storage::disk('public')->url(\App\Enums\FileStorage::Assets->publicPath().$asset->image) }}" alt="{{ trans('hams/assets.photo_alt', ['tag' => $asset->asset_tag]) }}" width="240" style="max-width:100%;height:auto"></dd></div>
                    @endif
                </dl>
                @unless ($asset->retired)
                    <div class="filter-actions pad">
                        <a class="button primary" href="{{ route('hams.assets.edit', $asset->id) }}">{{ trans('hams/assets.edit') }}</a>
                        @if ($canRetire)<a class="button danger" href="{{ route('hams.assets.retire.form', $asset->id) }}">{{ trans('hams/assets.retire') }}</a>@endif
                    </div>
                @endunless
            </section>

            <section class="panel">
                <header class="panel-head"><h2>{{ trans('hams/assets.history') }}</h2><a href="{{ route('hams.history.index', ['asset' => $asset->id]) }}">{{ trans('hams.history.full_history') }}</a></header>
                @forelse ($history as $event)
                    <article class="event">
                        <strong>{{ $event->summary && $event->action === 'moved' ? $event->summary : trans('hams/assets.actions.'.$event->action) }}</strong>
                        <small>{{ $event->actor_name }} &middot; {{ $event->role }} &middot; {{ $event->created_at }}</small>
                        @foreach (collect(json_decode($event->changes ?? 'null', true))->except('meta') as $field => $change)
                            <p>{{ $field }}: {{ $change['old'] ?? '—' }} &rarr; {{ $change['new'] ?? '—' }}</p>
                        @endforeach
                        @if ($event->reason)<p>{{ trans('hams/assets.reason') }}: {{ $event->reason }}</p>@endif
                    </article>
                @empty
                    <p class="pad">{{ trans('hams/assets.no_history') }}</p>
                @endforelse
            </section>
        </div>

        <div>
            @if (! $asset->retired)
                <section class="panel">
                    <header class="panel-head"><h2>{{ trans('hams/assets.move') }}</h2></header>
                    <form method="post" action="{{ route('hams.assets.move', $asset->id) }}" class="property-fields">
                        @csrf
                        <input type="hidden" name="version" value="{{ $version }}">
                        @include('hams.assets.room-picker', ['current' => $asset->location_id])
                        <label>{{ trans('hams/assets.reason_optional') }}<textarea name="reason" maxlength="500" rows="2">{{ (is_string(old('reason')) ? old('reason') : '') }}</textarea></label>
                        <button class="button primary">{{ trans('hams/assets.move_submit') }}</button>
                    </form>
                </section>
            @elseif ($canRetire)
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
