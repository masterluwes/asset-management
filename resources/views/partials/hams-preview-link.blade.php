@env('local')
    <a href="{{ url('/hams/index.html') }}" class="btn btn-default btn-block">
        <i class="fas fa-layer-group" aria-hidden="true"></i>
        <span>{{ trans('general.hams_preview_link') }}</span>
    </a>
@endenv
