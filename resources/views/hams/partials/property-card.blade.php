{{-- Sidebar card naming the property and role; the same markup as propertyCard() in public/hams/workspace.js. --}}
@php($hotel = auth()->user()->companies()->whereNotNull('property_code')->first(['companies.name', 'companies.property_code']))
<div class="property-card" title="{{ ($hotel ? $hotel->name.' · '.$hotel->property_code : trans('general.hams_all_properties')).' · '.trans('general.hams_roles.'.auth()->user()->hamsRole()) }}">
    <span class="property-dot" aria-hidden="true"></span>
    <div>
        <strong>{{ $hotel->name ?? trans('general.hams_all_properties') }}</strong>
        <small>@if ($hotel){{ $hotel->property_code }} &middot; @endif{{ trans('general.hams_roles.'.auth()->user()->hamsRole()) }}</small>
    </div>
</div>
