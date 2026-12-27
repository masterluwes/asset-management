{{-- What is wrong with the asset and the next step, before anything else on the page. --}}
@php
    $user = auth()->user();
    $mayRepair = $canEdit || $user->hasHamsAccess(['maintenance']);
    $what = $asset->problem ?: $asset->condition_note;
    $when = fn ($at) => \App\Helpers\HamsTime::date($at);
@endphp
@if (in_array($asset->state, ['send', 'missing', 'repair'], true))
    <section class="asset-problem" data-state="{{ $asset->state }}" aria-labelledby="asset-problem-title">
        <span class="asset-problem-icon"><i class="fas {{ $asset->state === 'repair' ? 'fa-wrench' : 'fa-flag' }}" aria-hidden="true"></i></span>
        <div>
            @if ($asset->state === 'repair')
                <h2 id="asset-problem-title">{{ $asset->sent_at ? trans('hams/repairs.in_repair_since', ['date' => $when($asset->sent_at)]) : trans('hams/repairs.in_repair') }}@if ($what): {{ $what }}@endif</h2>
                <ul class="repair-steps">
                    @if ($asset->sent_at)<li>{{ trans('hams/repairs.sent_by', ['name' => $asset->sent_by_name, 'date' => $when($asset->sent_at)]) }}</li>@endif
                    <li>{{ $asset->started_at ? trans('hams/repairs.started_by', ['name' => $asset->started_by_name, 'date' => $when($asset->started_at)]) : ($asset->fixed_at ? '' : trans('hams/repairs.not_started')) }}</li>
                    @if ($asset->fixed_at)<li>{{ trans('hams/repairs.fixed_by', ['name' => $asset->fixed_by_name, 'date' => $when($asset->fixed_at)]) }}@if ($asset->fixed_note): {{ $asset->fixed_note }}@endif</li>@endif
                    @if ($asset->condition === 'missing' && (! $asset->sent_at || $asset->condition_at > $asset->sent_at))<li><strong>{{ trans('hams/repairs.missing_since', ['date' => $when($asset->condition_at)]) }}</strong></li>@endif
                </ul>
            @else
                @php($result = $asset->condition === 'missing' ? 'missing' : 'defective')
                <h2 id="asset-problem-title">{{ $what ? trans('hams/inspections.problem_with_note', ['result' => trans('hams/inspections.results.'.$result), 'note' => $what]) : trans('hams/inspections.results.'.$result) }}</h2>
                <p>{{ $asset->reported_at && ! $asset->sent_at
                    ? trans('hams/inspections.reported_by', ['name' => $asset->reported_by_name, 'date' => \App\Helpers\HamsTime::dateTime($asset->reported_at)])
                    : trans('hams/inspections.reported_by', ['name' => $asset->condition_by, 'date' => \App\Helpers\HamsTime::dateTime($asset->condition_at)]) }}
                    @if ($asset->condition_inspection && in_array($asset->condition, ['defective', 'missing'], true) && $user->hamsCan('inspect_rooms'))<a href="{{ route('hams.inspections.show', $asset->condition_inspection) }}">{{ trans('hams/assets.view_inspection') }}</a>@elseif ($asset->room && ! $user->hamsCan('inspect_rooms'))<a href="{{ route('hams.assets.rooms', ['room' => $asset->location_id]) }}">{{ trans('hams/assets.open_room', ['room' => $asset->room]) }}</a>@endif</p>
            @endif
            @if ($asset->urgent || $asset->room_blocked)
                <p class="problem-flags">
                    @if ($asset->urgent)<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.urgent') }}</span>@endif
                    @if ($asset->room_blocked)<span class="inventory-condition" data-tone="danger">{{ trans('hams/repairs.room_blocked') }}</span>@endif
                </p>
            @endif
            @if ($asset->problem_photo)<a class="problem-photo" href="{{ $photo = \App\Helpers\HamsPhotos::problemUrl($asset->problem_photo) }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ trans('hams/repairs.photo_of_problem') }}" width="120" height="90"></a>@endif
        </div>
        <div class="problem-actions">
            @if ($asset->state === 'repair')
                @if ($mayRepair && ! $asset->started_at && ! $asset->fixed_at)<form method="post" action="{{ route('hams.assets.start', $asset->id) }}">@csrf<button @class(['button', 'primary' => ! $canEdit])>{{ trans('hams/repairs.start') }}</button></form>@endif
                @if ($mayRepair && ! $asset->fixed_at)<button type="button" @class(['button', 'primary' => ! $canEdit && $asset->started_at]) data-opens="mark-fixed">{{ trans('hams/repairs.fixed') }}</button>@endif
                @if ($canEdit)<form method="post" action="{{ route('hams.assets.back', $asset->id) }}">@csrf<button @class(['button', 'primary' => (bool) $asset->fixed_at])>{{ trans('hams/repairs.back') }}</button></form>@endif
            @elseif ($canEdit)
                <form method="post" action="{{ route('hams.assets.back', $asset->id) }}">@csrf<button class="button">{{ trans('hams/repairs.nothing_wrong') }}</button></form>
                <button type="button" class="button primary" data-opens="send-for-repair"><i class="fas fa-wrench" aria-hidden="true"></i>{{ trans('hams/repairs.send') }}</button>
            @endif
        </div>
    </section>
@endif
@if ($canEdit && ! in_array($asset->state, ['repair', 'retired'], true))
    <x-hams-dialog id="send-for-repair" :title="trans('hams/repairs.send')">
        <form method="post" action="{{ route('hams.assets.send') }}" class="property-fields">
            @csrf <input type="hidden" name="ids[]" value="{{ $asset->id }}">
            <label>{{ trans('hams/repairs.wrong') }}<textarea name="problem" rows="2" maxlength="500">{{ $what }}</textarea><small>{{ trans('hams/repairs.send_hint') }}</small></label>
            <label class="check-line"><input type="checkbox" name="urgent" value="1"> <span>{{ trans('hams/repairs.urgent') }}</span></label>
            <label class="check-line"><input type="checkbox" name="room_blocked" value="1"> <span>{{ trans('hams/repairs.room_blocked') }}</span></label>
            <x-hams-dialog-buttons :label="trans('hams/repairs.send')" />
        </form>
    </x-hams-dialog>
@endif
@if ($mayRepair && $asset->state === 'repair' && ! $asset->fixed_at)
    <x-hams-dialog id="mark-fixed" :title="trans('hams/repairs.fixed')" :open="request()->boolean('fixed')">
        <form method="post" action="{{ route('hams.assets.fixed', $asset->id) }}" class="property-fields">
            @csrf
            <label>{{ trans('hams/repairs.fixed_note') }}<textarea name="note" rows="3" maxlength="500"></textarea></label>
            <x-hams-dialog-buttons :label="trans('hams/repairs.fixed')" />
        </form>
    </x-hams-dialog>
@endif
@if (! $canEdit && $asset->state === 'ok')
    <x-hams-dialog id="report-problem" :title="trans('hams/repairs.report')" :open="$errors->hasAny(['problem', 'photo'])">
        <form method="post" action="{{ route('hams.assets.report', $asset->id) }}" enctype="multipart/form-data" class="property-fields">
            @csrf
            <label>{{ trans('hams/repairs.wrong') }}<textarea name="problem" rows="3" maxlength="500" required>{{ is_string(old('problem')) ? old('problem') : '' }}</textarea><small>{{ trans('hams/repairs.problem_hint') }}</small></label>
            <label>{{ trans('hams/assets.photo') }}<input type="file" name="photo" accept="image/*"></label>
            <x-hams-dialog-buttons :label="trans('hams/repairs.report_send')" />
        </form>
    </x-hams-dialog>
@endif
