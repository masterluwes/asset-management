{{-- A form in a small window over the page. A button with data-opens="{id}" opens it (public/hams/forms.js); :open opens it
     with the page, for a form that was refused. Keep it outside tables and .panel, whose styles would reach into it. --}}
@props(['id', 'title', 'open' => false])
<dialog id="{{ $id }}" class="form-dialog" aria-labelledby="{{ $id }}-title" @if ($open) data-open @endif>
    <header class="dialog-head">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" class="icon-button" data-close aria-label="{{ trans('general.close') }}"><i class="fas fa-times" aria-hidden="true"></i></button>
    </header>
    {{ $slot }}
</dialog>
