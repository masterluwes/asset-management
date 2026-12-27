@extends('hams.assets.layout')
@section('title', trans('hams/assets.added_title'))
@section('subtitle', $found->isEmpty() ? '' : trans_choice('hams/assets.added_intro', $found->count(), ['count' => $found->count()]))
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}">@endpush
@section('crumbs')<a href="{{ session('hams.asset_list', route('hams.assets.index')) }}">{{ trans('hams/assets.title') }}</a> / @endsection
@section('page')
    @include('hams.partials.top-error', ['beside' => []])
    <section class="panel">
        @if ($found->isEmpty())
            <div class="empty"><strong>{{ trans('hams/assets.added_none') }}</strong><p>{{ trans('hams/assets.added_none_hint') }}</p></div>
        @else
            <table class="stacked added-table">
                <thead><tr><th scope="col">{{ trans('hams/assets.room') }}</th><th scope="col">{{ trans('hams/assets.asset') }}</th><th scope="col">{{ trans('hams/assets.added_by') }}</th><th scope="col">{{ trans('hams/assets.added_said') }}</th><th scope="col"><span class="sr-only">{{ trans('general.actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($found as $row)
                        <tr>
                            <td><strong class="room-number">{{ $row->room }}</strong><small>{{ ctype_digit((string) $row->floor) ? trans('hams/assets.floor_label', ['floor' => $row->floor]) : $row->floor }}</small></td>
                            <td><a href="{{ route('hams.assets.show', $row->asset_id) }}">{{ $row->type }}</a><small>{{ $row->asset_tag }}</small></td>
                            <td>{{ $row->added_by_name }}<small>{{ \App\Helpers\HamsTime::dateTime($row->created_at) }}</small></td>
                            <td>{{ trans('hams/assets.added_sources.'.$row->source) }}@if ($row->missing)<small class="hint-missing">{{ trans('hams/assets.added_missing', ['room' => $row->missing->hams_room_number, 'type' => mb_strtolower($row->type)]) }}</small>@endif</td>
                            <td class="row-actions">@if ($canFix)<button type="button" class="button small" data-opens="fix-{{ $row->id }}">{{ trans('hams/assets.added_fix') }}<span class="sr-only"> {{ $row->type }} {{ $row->room }}</span></button>@endif
                                <form method="post" action="{{ route('hams.assets.added.right', $row->id) }}">@csrf<button class="button small"><i class="fas fa-check" aria-hidden="true"></i>{{ trans('hams/assets.added_right') }}<span class="sr-only"> {{ $row->type }} {{ $row->room }}</span></button></form></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    {{-- Putting one right retires the wrong record, so it needs that right. --}}
    @foreach ($canFix ? $found : [] as $row)
        <x-hams-dialog :id="'fix-'.$row->id" :title="trans('hams/assets.added_wrong', ['type' => mb_strtolower($row->type)])">
            <form method="post" action="{{ route('hams.assets.added.fix', $row->id) }}" class="property-fields fix-form">
                @csrf
                <p>{{ trans('hams/inspections.inspection_room', ['room' => $row->room]) }}, {{ $row->asset_tag }}, {{ trans('hams/assets.added_by_name', ['name' => $row->added_by_name]) }}</p>
                @if ($row->others->isNotEmpty())
                    <div class="fix-choice"><label><input type="radio" name="fix" value="same" required @checked($row->missing)><span>{{ trans('hams/assets.fix_same') }}<small>{{ trans('hams/assets.fix_same_hint') }}</small></span></label>
                        <select name="asset" aria-label="{{ trans('hams/assets.fix_same') }}">@foreach ($row->others as $other)<option value="{{ $other->id }}">{{ trans('hams/inspections.inspection_room', ['room' => $other->hams_room_number]) }}, {{ $other->asset_tag }}{{ $other->condition === 'missing' ? ' ('.trans('hams/inspections.results.missing').')' : '' }}</option>@endforeach</select></div>
                @endif
                <div class="fix-choice"><label><input type="radio" name="fix" value="type" required><span>{{ trans('hams/assets.fix_type') }}<small>{{ trans('hams/assets.fix_type_hint') }}</small></span></label>
                    <select name="model" aria-label="{{ trans('hams/assets.fix_type_choose') }}"><option value="">{{ trans('hams/assets.fix_type_choose') }}</option>@foreach ($models as $type => $options)<optgroup label="{{ $type }}">@foreach ($options as $model)<option value="{{ $model->id }}">{{ $model->name }}</option>@endforeach</optgroup>@endforeach</select></div>
                <div class="fix-choice"><label><input type="radio" name="fix" value="gone" required><span>{{ trans('hams/assets.fix_gone') }}<small>{{ trans('hams/assets.fix_gone_hint') }}</small></span></label></div>
                <x-hams-dialog-buttons :label="trans('hams/assets.added_save')" />
            </form>
        </x-hams-dialog>
    @endforeach
@stop
