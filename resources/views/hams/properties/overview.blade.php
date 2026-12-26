<div class="metrics live-totals">
    @foreach (['Properties' => $total, 'Active' => $active, 'Inactive' => $total - $active] as $label => $count)
        <a class="metric" href="{{ route('hams.properties.index', $label === 'Properties' ? [] : ['status' => strtolower($label)]) }}">
            <span class="metric-heading"><span class="tile {{ $label === 'Active' ? 'teal' : ($label === 'Inactive' ? 'amber' : 'blue') }}"></span>{{ $label }}</span>
            <span class="metric-value"><strong>{{ $count }}</strong><i class="fas fa-arrow-right" aria-hidden="true"></i></span>
        </a>
    @endforeach
</div>
<section class="panel">
    <header class="panel-head">
        <h2>Property directory</h2>
        <a class="button primary" href="{{ route('hams.properties.index') }}#create"><i class="fas fa-plus" aria-hidden="true"></i>Add property</a>
    </header>
    @include('hams.properties.table', ['properties' => $latest])
    <div class="list-foot"><a class="button small" href="{{ route('hams.properties.index') }}">View all properties</a></div>
</section>
