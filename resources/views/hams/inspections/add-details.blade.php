@extends('hams.inspections.layout')
@push('head')<script defer src="{{ asset('hams/inspections.js') }}?v={{ filemtime(public_path('hams/inspections.js')) }}"></script>@endpush
@section('offline', trans('hams/inspections.add_offline'))
@php($source = in_array(old('source'), ['new', 'moved', 'unsure'], true) ? old('source') : null)
@section('inspection')
    <a class="back-link" href="{{ route('hams.inspections.add', $checklist->id) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/inspections.add_title') }}</a>
    <div class="checklist-head"><h1>{{ $number > 1 ? trans('hams/inspections.numbered', ['name' => $type->name, 'number' => $number, 'count' => $number]) : $type->name }}</h1><p>{{ trans('hams/inspections.inspection_room', ['room' => $room->hams_room_number]) }}{{ $room->class ? ', '.$room->class : '' }}</p></div>
    <form method="POST" action="{{ route('hams.inspections.add.store', $checklist->id) }}" enctype="multipart/form-data" class="add-form" data-add-found data-check-connection data-offline="{{ trans('hams/inspections.add_offline') }}">
        @csrf
        <input type="hidden" name="token" value="{{ is_string(old('token')) ? old('token') : \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="type" value="{{ $type->id }}">
        @if ($area)<input type="hidden" name="area" value="{{ $area }}">@endif
        <fieldset class="add-source" required>
            <legend>{{ trans('hams/inspections.add_source') }}</legend>
            @foreach (['new', 'moved', 'unsure'] as $choice)
                @continue($choice === 'moved' && $elsewhere->isEmpty())
                <label><input type="radio" name="source" value="{{ $choice }}" @checked($source === $choice)><span>{{ trans('hams/inspections.add_sources.'.$choice) }}</span></label>
            @endforeach
        </fieldset>
        @if ($elsewhere->isNotEmpty())
            <section class="add-from" data-from>
                <label>{{ trans('hams/inspections.add_from_room') }}<input type="search" data-from-room autocomplete="off" @if ($elsewhere->every(fn ($asset) => ctype_digit($asset->hams_room_number))) inputmode="numeric" @endif></label>
                <div class="add-source" role="radiogroup" aria-label="{{ trans('hams/inspections.add_from_room') }}">
                    @foreach ($elsewhere as $asset)
                        <label data-room="{{ mb_strtolower($asset->hams_room_number) }}"><input type="radio" name="asset" value="{{ $asset->id }}" @checked((string) old('asset') === (string) $asset->id)><span>{{ trans('hams/inspections.inspection_room', ['room' => $asset->hams_room_number]) }}<small>{{ $asset->model }}, {{ $asset->asset_tag }}</small></span></label>
                    @endforeach
                </div>
                <p class="pad" data-no-room role="status" hidden>{{ trans('hams/inspections.add_from_none', ['type' => mb_strtolower($type->name)]) }}</p>
                <p class="add-note">{{ trans('hams/inspections.add_from_hint') }}</p>
            </section>
        @endif
        <div class="add-new" data-new>
            @if ($models->count() > 1)
                <label>{{ trans('hams/inspections.add_model') }}<select name="model">@foreach ($models as $choice)<option value="{{ $choice->id }}" @selected((int) old('model', $model) === $choice->id)>{{ $choice->name }}</option>@endforeach</select></label>
            @else<input type="hidden" name="model" value="{{ $model }}">@endif
            <label><span>{{ trans('hams/assets.serial') }} <small>{{ trans('hams/inspections.optional') }}</small></span><input name="serial" maxlength="191" autocomplete="off" autocapitalize="characters" spellcheck="false" value="{{ is_string(old('serial')) ? old('serial') : '' }}" aria-describedby="serial-hint"><small id="serial-hint">{{ trans('hams/inspections.add_serial_hint') }}</small></label>
            <label><span>{{ trans('hams/assets.photo') }} <small>{{ trans('hams/inspections.optional') }}</small></span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        </div>
        <div class="submit-bar"><button class="button primary" data-add-label="{{ trans('hams/inspections.add_to_room', ['room' => $room->hams_room_number]) }}" data-move-label="{{ trans('hams/inspections.move_to_room', ['room' => $room->hams_room_number]) }}">{{ trans('hams/inspections.add_to_room', ['room' => $room->hams_room_number]) }}</button></div>
    </form>
@stop
