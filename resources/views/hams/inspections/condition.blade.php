@once
    @push('head')
        <link rel="stylesheet" href="{{ asset('hams/inspections.css') }}">
    @endpush
@endonce
@if ($condition)
    <small class="last-condition" data-condition="{{ $condition->condition }}">
        {{ trans('hams/inspections.last_condition', ['result' => trans('hams/inspections.results.'.$condition->condition), 'date' => now()->parse($condition->condition_at)->format('M j, Y')]) }}
        @if ($condition->condition !== 'working')<span class="defect-flag">{{ trans('hams/inspections.needs_defect_report') }}</span>@endif
    </small>
@endif
