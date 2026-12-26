@extends('hams.properties.layout')
@section('directory')
    <div class="page-head">
        <h1>Properties</h1>
        <div class="page-actions"><a class="button primary" href="{{ route('hams.properties.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>Add property</a></div>
    </div>
        <section class="panel">
            <header class="panel-head">
                <h2>Property directory</h2>
                <nav class="status-options" aria-label="Filter properties">
                    @foreach (['all', 'active', 'inactive'] as $status)
                        <a @if (request('status', 'all') === $status) aria-current="page" @endif href="{{ route('hams.properties.index', ['status' => $status]) }}">{{ ucfirst($status) }}</a>
                    @endforeach
                </nav>
            </header>
            @include('hams.properties.table')
            @include('hams.properties.pager', ['items' => $properties])
        </section>
@stop
