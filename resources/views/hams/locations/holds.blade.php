{{-- What a room type holds, by area. $areas is area => asset type => quantity. --}}
<div class="area-lists">
    @foreach ($areas as $area => $types)
        <section @if ($area === 'kitchen') data-kitchen-list @endif>
            <h3>{{ $area === '' ? trans('hams/room-classes.area_other') : trans('hams/room-classes.areas.'.$area) }} <small>{{ $types->sum() }}</small></h3>
            <ul>
                @foreach ($types as $type => $count)<li>{{ $type }}@if ($count > 1) <strong>× {{ $count }}</strong>@endif</li>@endforeach
            </ul>
        </section>
    @endforeach
</div>
