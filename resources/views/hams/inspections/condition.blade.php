@once
    @push('head')
        <link rel="stylesheet" href="{{ asset('hams/inspections.css') }}">
    @endpush
@endonce
@if ($condition)
    <small class="last-condition" data-condition="{{ $condition->condition }}">
        {{ trans('hams/inspections.last_condition', ['result' => trans('hams/inspections.results.'.$condition->condition), 'date' => \App\Helpers\HamsTime::date($condition->condition_at)]) }}
        @if ($condition->condition !== 'working')<span class="defect-flag">{{ trans('hams/inspections.needs_defect_report') }}</span>@endif
    </small>
@endif
