@if (in_array(request()->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true) || (request()->server('REMOTE_ADDR') === '172.19.0.1' && in_array(request()->getHttpHost(), ['localhost:8000', '127.0.0.1:8000'], true)))
    <a href="{{ url('/hams/index.html') }}" class="btn btn-default btn-block">
        <i class="fas fa-hotel" aria-hidden="true"></i>
        <span>HAMS workspace · Development preview</span>
    </a>
@endif
