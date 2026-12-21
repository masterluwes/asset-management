{{--
    One friendly error page (TI2-186). Each errors/{code} view passes $code; nothing from the exception is shown,
    only plain words, a way back and a reference code that is also in the server log.
--}}
@extends('layouts.hams')
@section('title', trans("hams/errors.{$code}_title"))
@push('head')
    <style>
        .error-page { min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; background: var(--canvas, #f3f6f6); }
        .error-card { max-width: 32rem; width: 100%; padding: 2rem; border: 1px solid var(--line, #e0e8e8); border-radius: var(--surface-radius, 10px); background: var(--paper, #fff); }
        .error-card h1 { margin: 0 0 .5rem; font-size: 1.5rem; color: var(--ink, #15262d); }
        .error-card p { margin: 0 0 1.25rem; color: var(--muted, #5a6b72); }
        .error-card .button { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 0 1.25rem; border-radius: var(--control-radius, 8px); background: var(--purple, #0b6f6b); color: #fff; text-decoration: none; font-weight: 600; }
        .error-card .button:hover { background: var(--accent-hover, #095a57); }
        .error-ref { margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--line, #e0e8e8); font-size: .875rem; }
        .error-ref code { font-size: 1rem; font-weight: 600; color: var(--ink, #15262d); letter-spacing: .05em; }
    </style>
@endpush
@section('content')
    <main class="error-page" id="main">
        <div class="error-card">
            <h1>{{ trans("hams/errors.{$code}_title") }}</h1>
            <p>{{ trans("hams/errors.{$code}_text") }}</p>
            @php
                // Never back to this same page (a 429 on the login page would loop) and never off-site.
                $backUrl = \App\Helpers\Helper::sameOriginUrl(url()->previous());
                $backUrl = ($backUrl && $backUrl !== url()->current()) ? $backUrl : url('/');
            @endphp
            <a class="button" href="{{ $backUrl }}">{{ trans('hams/errors.go_back') }}</a>
            <div class="error-ref">
                {{ trans('hams/errors.reference') }}: <code>{{ \App\Exceptions\Handler::referenceCode() }}</code>
                <p>{{ trans('hams/errors.reference_hint') }}</p>
            </div>
        </div>
    </main>
@endsection
