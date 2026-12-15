@extends('layouts.hams')

@section('title', trans('hams.revoke_access'))

@push('head')
    <link rel="stylesheet" href="{{ url('hams/sign-in.css') }}">
    <link rel="stylesheet" href="{{ url('hams/access.css') }}">
@endpush

@section('content')
<main id="main" class="access" tabindex="-1">
    <header class="page-head">
        <div>
            <h1>{{ trans('hams.revoke_access') }}</h1>
            <p>{{ trans('hams.revoke_intro', ['name' => $user->full_name]) }}</p>
        </div>
        <a class="button" href="{{ route('hams.access.index') }}">{{ trans('general.cancel') }}</a>
    </header>

    @include('partials.hams-notices')

    <section class="panel">
        <dl class="facts">
            <div><dt>{{ trans('hams.name') }}</dt><dd>{{ $user->full_name }}</dd></div>
            <div><dt>{{ trans('hams.email') }}</dt><dd>{{ $user->email }}</dd></div>
            <div><dt>{{ trans('hams.role') }}</dt><dd>{{ $user->hamsRole() ? trans('hams.roles.'.$user->hamsRole()) : trans('hams.no_role') }}</dd></div>
            <div><dt>{{ trans('hams.property') }}</dt><dd>{{ $user->companies->pluck('name')->join(', ') ?: trans('hams.no_property') }}</dd></div>
        </dl>

        <form method="POST" action="{{ route('hams.access.revoke', $user) }}" class="pad">
            @csrf

            @if ($lastPropertyAdmin)
                <p class="notice error" role="alert">{{ trans('hams.last_admin_warning', ['property' => $user->companies->pluck('name')->join(', ')]) }}</p>
            @endif

            <label>{{ trans('hams.reason') }}
                <textarea name="reason" required maxlength="1000" rows="3">{{ old('reason') }}</textarea>
            </label>

            @if ($colleagues->isNotEmpty())
                <fieldset>
                    <legend>{{ trans('hams.also_revoke', ['property' => $user->companies->pluck('name')->join(', ')]) }}</legend>
                    @foreach ($colleagues as $colleague)
                        <label class="check">
                            <input type="checkbox" name="also_revoke[]" value="{{ $colleague->id }}">
                            {{ $colleague->full_name }} · {{ $colleague->hamsRole() ? trans('hams.roles.'.$colleague->hamsRole()) : trans('hams.no_role') }}
                        </label>
                    @endforeach
                    <p class="hint">{{ trans('hams.whole_hotel') }}</p>
                </fieldset>
            @endif

            <div class="footer"><button type="submit" class="button primary danger">{{ trans('hams.revoke_access') }}</button></div>
        </form>
    </section>
</main>
@stop
