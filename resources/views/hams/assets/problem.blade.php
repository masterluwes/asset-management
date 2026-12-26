{{-- What is wrong with the asset, who found it and when, before anything else on the page. --}}
@if (in_array($asset->condition, ['defective', 'missing'], true) && ! $asset->retired)
    @php($result = trans('hams/inspections.results.'.$asset->condition))
    <section class="asset-problem" aria-labelledby="asset-problem-title">
        <span class="asset-problem-icon"><i class="fas fa-flag" aria-hidden="true"></i></span>
        <div>
            <h2 id="asset-problem-title">{{ $asset->condition_note ? trans('hams/inspections.problem_with_note', ['result' => $result, 'note' => $asset->condition_note]) : $result }}</h2>
            <p>{{ trans('hams/inspections.reported_by', ['name' => $asset->condition_by, 'date' => \App\Helpers\HamsTime::dateTime($asset->condition_at)]) }}</p>
        </div>
        @if (auth()->user()->hamsCan('inspect_rooms'))
            <a class="button" href="{{ route('hams.inspections.show', $asset->condition_inspection) }}">{{ trans('hams/assets.view_inspection') }}</a>
        @elseif ($asset->room)
            <a class="button" href="{{ route('hams.assets.rooms', ['room' => $asset->location_id]) }}">{{ trans('hams/assets.open_room', ['room' => $asset->room]) }}</a>
        @endif
    </section>
@endif
