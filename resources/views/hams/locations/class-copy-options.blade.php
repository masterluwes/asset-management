@foreach (['copy_own' => $ownClasses, 'copy_usual' => $usualClasses] as $group => $choices)
    @continue($choices->isEmpty())
    <optgroup label="{{ trans('hams/room-classes.'.$group) }}">
        @foreach ($choices as $value => $choice)
            <option value="{{ $value }}" @if ($choice->kitchen) data-has-kitchen @endif @selected(($copied ?? '') === (string) $value)>{{ $choice->label }}</option>
        @endforeach
    </optgroup>
@endforeach
