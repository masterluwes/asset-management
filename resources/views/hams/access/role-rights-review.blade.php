{{-- The changes to the roles in plain words (TI2-179), with the reason; nothing is saved until Save changes. --}}
@extends('hams.shell')

@section('title', trans('hams/role-rights.review_title'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
@endpush

@section('shell')
<main id="main" class="access" tabindex="-1">
    <header class="page-head">
        <div>
            <h1>{{ trans('hams/role-rights.review_title') }}</h1>
            <p>{{ trans('hams/role-rights.review_intro') }}</p>
        </div>
        <a class="button" href="{{ route('hams.access.rights.index', ['rights' => $chosen]) }}">{{ trans('hams/role-rights.keep_editing') }}</a>
    </header>

    @if (session('error'))
        <p class="notice error" role="alert">{{ session('error') }}</p>
    @endif

    @foreach ($changes as $role => $change)
        <section class="panel">
            <header class="panel-head"><h2>{{ trans('hams.roles.'.$role) }}</h2><span>{{ trans_choice('hams/role-rights.people', $people[$role]) }}</span></header>
            <div class="pad role-changes">
                @foreach (['on' => 'will', 'off' => 'will_not'] as $way => $label)
                    @if ($change[$way])
                        <h3>{{ trans('hams/role-rights.'.$label) }}</h3>
                        <ul>
                            @foreach ($change[$way] as $right)
                                <li>{{ trans('hams/role-rights.rights.'.$right) }}</li>
                            @endforeach
                        </ul>
                    @endif
                @endforeach
            </div>
        </section>
    @endforeach

    <section class="panel">
        <form method="POST" action="{{ route('hams.access.rights.update') }}" class="pad">
            @csrf
            <input type="hidden" name="version" value="{{ $version }}">
            @foreach ($chosen as $role => $rights)
                @foreach ($rights as $right)
                    <input type="hidden" name="rights[{{ $role }}][]" value="{{ $right }}">
                @endforeach
            @endforeach
            <label>{{ trans('hams/role-rights.reason') }}
                <textarea name="reason" required maxlength="1000" rows="3" @error('reason') aria-invalid="true" @enderror>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                <small class="hint">{{ trans('hams/role-rights.reason_hint') }}</small>
                @error('reason')<span class="error">{{ $message }}</span>@enderror
            </label>
            <div class="footer"><button type="submit" class="button primary">{{ trans('hams/role-rights.save') }}</button></div>
        </form>
    </section>
</main>
@stop
