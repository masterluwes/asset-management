@extends('hams.shell')
@php($title = $rooms->count() === 1 && $oldName ? trans('hams/rooms.change_one', ['room' => $rooms->first()->hams_room_number, 'old' => $oldName, 'new' => $name]) : trans('hams/rooms.change_many', ['count' => $rooms->count(), 'new' => $name]))
@section('title', trans('hams/rooms.change_save'))
@section('crumbs')<a href="{{ route('hams.locations.index', ['floor' => $rooms->first()->parent_id]) }}">{{ trans('hams/locations.title') }}</a> / @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/rooms.css') }}?v={{ filemtime(public_path('hams/rooms.css')) }}">@endpush
@php($list = fn ($types) => $types->map(fn ($count, $type) => $count > 1 ? $type.' × '.$count : $type)->implode(', '))
@section('shell')
        <main id="main" class="property-main">
            @include('hams.partials.top-error', ['beside' => []])
            <div class="page-head"><div class="page-title"><h1>{{ $title }}</h1><p class="page-subtitle">{{ trans('hams/rooms.change_note') }}</p></div></div>
            <form method="post" action="{{ route('hams.locations.rooms.type') }}" class="panel change-type">
                @csrf
                <input type="hidden" name="confirmed" value="1"><input type="hidden" name="bulk_type" value="{{ $type }}">
                @foreach ($rooms as $room)<input type="hidden" name="rooms[]" value="{{ $room->id }}">@endforeach
                @if ($rooms->count() > 1)<section><h2>{{ trans('hams/rooms.change_rooms') }}</h2><p class="room-list">{{ $rooms->pluck('hams_room_number')->implode(', ') }}</p></section>@endif
                <section><h2>{{ trans('hams/rooms.change_add') }}</h2>
                    @if ($toAdd->isEmpty())<p>{{ trans('hams/rooms.change_add_none', ['type' => $name]) }}</p>@else<p><strong>{{ $list($toAdd) }}</strong></p><small>{{ trans('hams/rooms.change_add_hint') }}</small>@endif</section>
                <section><h2>{{ trans('hams/rooms.change_extra', ['type' => $name]) }}</h2>
                    @if ($extra->isEmpty())<p>{{ trans('hams/rooms.change_extra_none', ['count' => $assets]) }}</p>@else<p><strong>{{ $list($extra) }}</strong></p><small>{{ trans('hams/rooms.change_extra_stay') }}</small>@endif</section>
                @if ($marks->isNotEmpty())
                    <section><h2>{{ trans('hams/rooms.change_marks') }}</h2>
                        @foreach ($marks as $mark)
                            <label class="room-choice"><input type="checkbox" name="keep[]" value="{{ $mark->id }}" checked> <span>{{ $rooms->count() > 1 ? $mark->room.' · ' : '' }}{{ $mark->type }} <small>{{ trans('hams/rooms.change_keep') }} &middot; {{ trans('hams/rooms.change_marked', ['date' => \App\Helpers\HamsTime::date($mark->date)]) }}</small></span></label>
                        @endforeach
                    </section>
                @endif
                <div class="form-actions"><a class="button" href="{{ $rooms->count() === 1 ? route('hams.locations.rooms.show', $rooms->first()->id) : route('hams.locations.index', ['floor' => $rooms->first()->parent_id]) }}">{{ trans('general.cancel') }}</a><button class="button primary">{{ trans('hams/rooms.change_save') }}</button></div>
            </form>
        </main>
@stop
