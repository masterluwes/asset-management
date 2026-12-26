<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>{{ trans('hams/labels.sheet') }} · {{ $property->name }}</title>
    {{-- A page of its own, so nothing but the labels goes to the printer. --}}
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #000; background: #eef0f6; font-family: "Segoe UI", Arial, sans-serif; }
        header { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; padding: 14px 20px; border-bottom: 1px solid #cfd4e4; background: #fff; }
        h1 { margin: 0; font-size: 18px; } header p { flex: 1 1 260px; margin: 0; color: #4d5672; font-size: 14px; }
        header a { display: inline-flex; align-items: center; min-height: 44px; color: #1f49b6; font-size: 15px; }
        button { min-height: 44px; padding: 0 20px; border: 0; border-radius: 8px; background: #2850c4; color: #fff; font: 600 15px "Segoe UI", Arial, sans-serif; cursor: pointer; }
        button:focus-visible, a:focus-visible { outline: 3px solid #1f49b6; outline-offset: 2px; }
        .sheet { display: grid; grid-template-columns: repeat(3, 63.5mm); grid-auto-rows: 33.9mm; gap: 0 2.5mm; width: 210mm; min-height: 297mm; margin: 20px auto; padding: 12.9mm 7.25mm; background: #fff; break-after: page; }
        .sheet:last-child { break-after: auto; }
        .label { display: grid; grid-template-columns: 24mm minmax(0, 1fr); align-items: center; gap: 2.5mm; padding: 2.5mm; overflow: hidden; }
        .label svg { display: block; width: 24mm; height: 24mm; }
        .label strong { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: 10.5pt; line-height: 1.15; }
        .label span { display: block; margin-top: 1mm; font-size: 9.5pt; }
        .label b { display: block; margin-top: 1mm; font-size: 8pt; font-weight: 600; overflow-wrap: anywhere; }
        @media screen { .label { outline: 1px dashed #c3c8d8; } .scroll { overflow-x: auto; } }
        @media print { @page { size: A4; margin: 0; } body { background: #fff; } header { display: none; } .sheet { margin: 0; } }
    </style>
</head>
<body>
    <header>
        <h1>{{ trans_choice('hams/labels.labels', $labels->total(), ['count' => number_format($labels->total())]) }}@if ($labels->lastPage() > 1) · {{ trans('hams/labels.page', ['page' => $labels->currentPage(), 'pages' => $labels->lastPage()]) }}@endif</h1>
        <p>{{ trans('hams/labels.sheet_hint') }}</p>
        @if ($labels->previousPageUrl())<a href="{{ $labels->previousPageUrl() }}">{{ trans('hams/labels.previous_page') }}</a>@endif
        @if ($labels->nextPageUrl())<a href="{{ $labels->nextPageUrl() }}">{{ trans('hams/labels.next_page') }}</a>@endif
        <a href="{{ route('hams.assets.labels') }}">{{ trans('hams/labels.back') }}</a>
        <button type="button" data-print>{{ trans('hams/labels.print') }}</button>
    </header>
    <main class="scroll">
        @foreach ($labels->getCollection()->chunk(24) as $sheet)
            <div class="sheet">
                @foreach ($sheet as $label)
                    <div class="label">{!! $qr($label->id) !!}<div><strong>{{ $label->name ?: ($label->type ?: $label->model) }}</strong><span>{{ $label->room ? trans('hams/labels.room', ['room' => $label->room]) : trans('hams/labels.no_room') }}</span><b>{{ $label->asset_tag }}</b></div></div>
                @endforeach
            </div>
        @endforeach
    </main>
    <script>
        document.querySelector("[data-print]").addEventListener("click", () => {
            fetch(@json(route('hams.assets.labels.printed')), { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": @json(csrf_token()) }, body: JSON.stringify({ ids: @json($labels->getCollection()->pluck('id')) }) });
            window.print();
        });
    </script>
</body>
</html>
