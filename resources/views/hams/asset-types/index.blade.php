@extends('hams.shell')
@section('title', trans('hams/departments.types.title'))
@section('shell')
        <main id="main" class="property-main">
            @if (session('success'))<p class="feedback" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="feedback error" role="alert">{{ $errors->first() }}</p>@endif
            <div class="page-head"><h1>{{ trans('hams/departments.types.title') }}</h1></div>
            <p class="location-intro">{{ trans('hams/departments.types.intro') }}</p>

            <section class="panel">
                <table class="sample-table">
                    <thead><tr>
                        <th>{{ trans('hams/departments.types.type') }}</th><th>{{ trans('hams/departments.types.code') }}</th>
                        <th>{{ trans('hams/departments.types.models') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($types as $type)
                        <tr>
                            <td data-label="{{ trans('hams/departments.types.type') }}"><strong>{{ $type->name }}</strong></td>
                            <td data-label="{{ trans('hams/departments.types.code') }}">
                                @if ($type->hams_code)
                                    {{ $type->hams_code }}
                                @else
                                    <form method="post" action="{{ route('hams.asset-types.update', $type->id) }}" class="inline-fields">
                                        @csrf @method('PATCH')
                                        <label><span class="sr-only">{{ trans('hams/departments.types.code') }}</span>
                                            <input name="code" required minlength="2" maxlength="4" pattern="[A-Za-z]{2,4}" autocomplete="off" placeholder="{{ trans('hams/departments.types.missing') }}">
                                        </label>
                                        <button class="button primary">{{ trans('hams/departments.types.set') }}</button>
                                    </form>
                                @endif
                            </td>
                            <td data-label="{{ trans('hams/departments.types.models') }}">{{ $type->models }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
        </main>
@stop
