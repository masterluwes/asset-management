{{-- What each role can do (TI2-179): one form for all roles; Review changes shows the effect before anything is saved. --}}
@extends('hams.shell')

@section('title', trans('hams/role-rights.title'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
@endpush

@section('shell')
<main id="main" class="access" tabindex="-1">
    <header class="page-head">
        <div>
            <h1>{{ trans('hams/role-rights.title') }}</h1>
            <p>{{ trans('hams/role-rights.intro') }}</p>
        </div>
        <a class="button" href="{{ route('hams.access.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ trans('hams/role-rights.back') }}</a>
    </header>

    @include('partials.hams-notices')

    <form method="GET" action="{{ route('hams.access.rights.review') }}">
        @foreach ($rights as $role => $roleRights)
            <section class="panel" aria-labelledby="role-{{ $role }}">
                <header class="panel-head"><h2 id="role-{{ $role }}">{{ trans('hams.roles.'.$role) }}</h2></header>
                <div class="pad role-rights">
                    <p>{{ trans('hams/role-rights.about.'.$role) }}</p>
                    <input type="hidden" name="rights[{{ $role }}][]" value="">
                    @foreach ($roleRights as $right => $on)
                        <label>
                            <input type="checkbox" name="rights[{{ $role }}][]" value="{{ $right }}" aria-describedby="hint-{{ $role }}-{{ $right }}" @checked($on)>
                            <span><strong>{{ trans('hams/role-rights.rights.'.$right) }}</strong>
                                <small class="hint" id="hint-{{ $role }}-{{ $right }}">{{ trans($role === 'staff' && $right === 'manage_assets' ? 'hams/role-rights.staff_manage_assets_hint' : 'hams/role-rights.hints.'.$right) }}</small></span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach

        <section class="panel" aria-labelledby="role-system">
            <header class="panel-head"><h2 id="role-system">{{ trans('hams.roles.system') }}</h2></header>
            <div class="pad role-rights">
                <p>{{ trans('hams/role-rights.about.system') }} {{ trans('hams/role-rights.always') }}</p>
                @foreach (['properties', 'accounts', 'asset_types'] as $right)
                    <label>
                        <input type="checkbox" checked disabled aria-describedby="hint-system-{{ $right }}">
                        <span><strong>{{ trans('hams/role-rights.rights.'.$right) }}</strong>
                            <small class="hint" id="hint-system-{{ $right }}">{{ trans('hams/role-rights.hints.'.$right) }}</small></span>
                    </label>
                @endforeach
            </div>
        </section>

        <div class="role-rights-actions"><button type="submit" class="button primary">{{ trans('hams/role-rights.review') }}</button></div>
    </form>
</main>
@stop
