{{-- The guide for a new property, above the page of each step ($step), and on the dashboard ($step null). Gone once all steps are done. --}}
@php($guide = \App\Helpers\HamsSetup::guide(auth()->user()))
@if ($guide)
    <section class="setup-guide" aria-label="{{ trans('hams/setup.title', ['name' => $guide['name']]) }}">
        <header>
            <div><h2>{{ trans('hams/setup.title', ['name' => $guide['name']]) }}</h2><p>{{ trans($step ? 'hams/setup.hint.'.$step : 'hams/setup.intro') }}</p></div>
            @if ($step !== $guide['current'])
                <a class="button primary" href="{{ $guide['steps'][$guide['current']]['url'] }}">{{ trans($step ? 'hams/setup.next' : 'hams/setup.continue', ['step' => trans('hams/setup.'.$guide['current'])]) }}</a>
            @endif
        </header>
        <ol aria-label="{{ trans('hams/setup.steps') }}">
            @foreach ($guide['steps'] as $name => $item)
                <li @class(['done' => $item['done'], 'current' => $name === ($step ?? $guide['current'])])>
                    <a href="{{ $item['url'] }}" @if ($name === $step) aria-current="step" @endif><span aria-hidden="true">@if ($item['done'])<i class="fas fa-check"></i>@else{{ $loop->iteration }}@endif</span>{{ trans('hams/setup.'.$name) }}@if ($item['done'])<b class="sr-only"> ({{ trans('hams/setup.done') }})</b>@endif</a>
                </li>
            @endforeach
        </ol>
    </section>
@endif
