@extends('hams.properties.layout')
@section('directory')
    <a href="{{ route('hams.properties.index') }}" class="button back-button"><i class="fas fa-arrow-left" aria-hidden="true"></i>All properties</a>
    <div class="page-head"><h1>{{ trans('hams.property_provisioning') }}</h1><span>{{ trans('hams.property_provisioning_hint') }}</span></div>
    @include('hams.properties.form')
@stop
