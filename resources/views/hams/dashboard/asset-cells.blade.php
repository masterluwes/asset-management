<td class="registry-room">@if ($asset->room)<strong>{{ $asset->room }}</strong><small>{{ $floorName($asset->floor) }}</small>@else<small>{{ trans('hams/assets.not_placed') }}</small>@endif</td>
<td class="registry-asset"><a href="{{ route('hams.assets.show', $asset->id) }}" data-row-link>{{ $asset->name ?: $asset->model }}</a><small>{{ $asset->asset_tag }}</small></td>
<td class="registry-wrong">{{ ($asset->problem ?: $asset->condition_note) ?: trans('hams/repairs.no_note') }}
    @if ($asset->urgent)<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.urgent') }}</span>@endif
    @if ($asset->room_blocked)<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.room_blocked') }}</span>@endif</td>
