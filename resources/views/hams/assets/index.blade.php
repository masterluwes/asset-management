@extends('hams.assets.layout')
@section('title', trans($page === 'rooms' ? 'hams/assets.rooms_title' : 'hams/assets.title'))
@push('head')<script defer src="{{ asset('hams/asset-list.js') }}"></script>@endpush
@section('page')
            <div class="intro-row">
                <p class="location-intro">{{ trans($page === 'rooms' ? 'hams/assets.rooms_intro' : 'hams/assets.intro', ['property' => $property->name]) }}</p>
                @if ($canManage)<a class="button primary" href="{{ route('hams.assets.create') }}"><i class="fas fa-plus" aria-hidden="true"></i> {{ trans('hams/assets.register') }}</a>@endif
            </div>

            @if ($canManage && ($unchecked = \App\Http\Controllers\HamsFoundAssetController::unchecked((int) request()->attributes->get('hamsCompanyIds')[0])->count()))
                <p class="feedback warning added-notice">{{ trans_choice('hams/assets.added_waiting', $unchecked, ['count' => $unchecked]) }} <a href="{{ route('hams.assets.added') }}">{{ trans('hams/assets.added_check') }}</a></p>
            @endif
            <section class="panel">
                <form method="get" action="{{ route($pageRoute) }}" id="asset-filters" class="asset-filters">
                    <label class="asset-search">{{ trans('hams/assets.search') }}
                        <span class="search-row">
                            <input type="search" name="q" maxlength="100" value="{{ $filters['q'] }}" autocomplete="off" aria-describedby="asset-search-hint">
                            {{-- On a phone the other filters are folded away with their Apply button. --}}
                            <button class="button primary search-go">{{ trans('hams/assets.search_button') }}</button>
                        </span>
                        <small id="asset-search-hint">{{ trans('hams/assets.search_hint') }}</small>
                    </label>
                    <button type="button" class="button filter-toggle" aria-expanded="false" aria-controls="asset-filters">
                        <i class="fas fa-filter" aria-hidden="true"></i> {{ trans('hams/assets.filters') }}
                        @if ($active = count(array_filter(\Illuminate\Support\Arr::except($filters, 'q'))))<span class="filter-count">{{ $active }}</span>@endif
                    </button>
                    <label>{{ trans('hams/assets.floor') }}
                        <select name="floor" data-floor-picker>
                            <option value="">{{ trans('hams/assets.any_floor') }}</option>
                            @foreach ($floors as $floor)
                                <option value="{{ $floor->id }}" @selected($filters['floor'] === (int) $floor->id)>{{ $floor->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.room') }}
                        <select name="room" data-room-picker>
                            <option value="">{{ trans('hams/assets.any_room') }}</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id }}" data-floor="{{ $room->parent_id }}" @selected($filters['room'] === (int) $room->id)>{{ $room->hams_room_number }}{{ $room->name !== $room->hams_room_number ? ' · '.$room->name : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.type') }}
                        <select name="type">
                            <option value="">{{ trans('hams/assets.any_type') }}</option>
                            @foreach ($types as $type)
                                <option value="{{ $type->id }}" @selected($filters['type'] === (int) $type->id)>{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.status') }}
                        <select name="status">
                            <option value="">{{ trans('hams/assets.any_status') }}</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->id }}" @selected($filters['status'] === (int) $status->id)>{{ $status->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ trans('hams/assets.condition') }}
                        <select name="condition">
                            <option value="">{{ trans('hams/assets.any_condition') }}</option>
                            <option value="open_defects" @selected($filters['condition'] === 'open_defects')>{{ trans('hams/assets.open_defects') }}</option>
                        </select>
                    </label>
                    <div class="filter-actions">
                        <button class="button primary">{{ trans('hams/assets.apply') }}</button>
                        <a class="button" href="{{ route($pageRoute) }}">{{ trans('hams/assets.clear') }}</a>
                    </div>
                </form>
            </section>

            <section class="panel">
                <header class="panel-head"><h2>{{ trans('hams/assets.results') }}</h2><p class="result-count" role="status">{{ trans_choice('hams/assets.count', $assets->total(), ['count' => number_format($assets->total())]) }}</p></header>
                @if ($assets->isEmpty())
                    <div class="empty">
                        <strong>{{ trans('hams/assets.none') }}</strong>
                        <p>{{ trans('hams/assets.none_hint') }}</p>
                        <a class="button" href="{{ route($pageRoute) }}">{{ trans('hams/assets.clear') }}</a>
                    </div>
                @else
                    <table class="sample-table wide-table asset-table" data-row-links>
                        <thead><tr>
                            <th>{{ trans('hams/assets.tag') }}</th><th>{{ trans('hams/assets.asset') }}</th><th>{{ trans('hams/assets.type') }}</th><th>{{ trans('hams/departments.department') }}</th>
                            <th>{{ trans('hams/assets.location') }}</th><th>{{ trans('hams/assets.status') }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($assets as $asset)
                            <tr>
                                <td data-label="{{ trans('hams/assets.tag') }}">
                                    {{-- Everyone who sees the list can open the asset page; asset-list.js makes the whole row open it too. --}}<a href="{{ route('hams.assets.show', $asset->id) }}" data-row-link>{{ $asset->asset_tag }}</a>
                                    @if ($asset->serial)<small class="room-name">{{ trans('hams/assets.serial') }} {{ $asset->serial }}</small>@endif
                                    @if ($asset->hams_old_label)<small class="room-name">{{ trans('hams/assets.old_label') }} {{ $asset->hams_old_label }}</small>@endif
                                </td>
                                <td data-label="{{ trans('hams/assets.asset') }}">{{ $asset->name ?: $asset->model }}</td>
                                <td data-label="{{ trans('hams/assets.type') }}">{{ $asset->type }}</td>
                                <td data-label="{{ trans('hams/departments.department') }}">{{ $asset->department ?: '—' }}</td>
                                <td data-label="{{ trans('hams/assets.location') }}">
                                    @if ($asset->room)
                                        {{ $asset->floor }} &middot; {{ $asset->room }}
                                        @if ($asset->room_name !== $asset->room)<small class="room-name">{{ $asset->room_name }}</small>@endif
                                    @else
                                        <span class="room-name">{{ trans('hams/assets.not_placed') }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ trans('hams/assets.status') }}">
                                    <x-hams-asset-badge :asset="$asset" />
                                    @php($problem = in_array($asset->condition, ['defective', 'missing'], true) && ! $asset->retired)
                                    @if ($problem && $asset->condition_note)<span class="problem-note">{{ \Illuminate\Support\Str::limit($asset->condition_note, 80) }}</span>@endif
                                    @include('hams.inspections.condition', ['condition' => $asset->condition ? $asset : null])
                                    @if ($problem)<small class="room-name">{{ trans('hams/assets.status_is', ['status' => $asset->status]) }}</small>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @include('hams.properties.pager', ['items' => $assets])
                @endif
            </section>
@stop
