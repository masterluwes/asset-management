@extends('hams.shell')
@section('title', trans('hams/inspections.rounds'))
@section('crumbs')<a href="{{ route('hams.inspections.index') }}">{{ trans('hams/inspections.title') }}</a> <b aria-hidden="true">/</b> @endsection
@push('head')<link rel="stylesheet" href="{{ asset('hams/inspections.css') }}?v={{ filemtime(public_path('hams/inspections.css')) }}">@endpush
@section('shell')
    <main id="main" class="property-main">
        <div class="page-head"><div class="page-title"><h1>{{ trans('hams/inspections.rounds') }}</h1><p class="page-subtitle">{{ trans('hams/inspections.rounds_hint') }}</p></div></div>
        @if ($people->isEmpty() || $floors->isEmpty())
            <section class="panel"><div class="empty"><strong>{{ trans($floors->isEmpty() ? 'hams/inspections.no_floors' : 'hams/inspections.rounds_nobody') }}</strong></div></section>
        @else
            <form method="post" action="{{ route('hams.inspections.rounds.save') }}" class="panel rounds">
                @csrf @method('PUT')
                @foreach ($floors as $floor)
                    <fieldset>
                        <legend>{{ ctype_digit((string) $floor->name) ? trans('hams/assets.floor_label', ['floor' => $floor->name]) : $floor->name }}</legend>
                        <div class="round-people">
                            @foreach ($people as $person)
                                <label><input type="checkbox" name="floors[{{ $floor->id }}][]" value="{{ $person->id }}" @checked(($assigned[$floor->id] ?? collect())->contains($person->id))> <span>{{ $person->display_name ?: $person->getFullNameAttribute() }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
                <div class="rounds-save"><a class="button" href="{{ route('hams.inspections.index') }}">{{ trans('general.cancel') }}</a><button class="button primary">{{ trans('general.save') }}</button></div>
            </form>
        @endif
    </main>
@stop
