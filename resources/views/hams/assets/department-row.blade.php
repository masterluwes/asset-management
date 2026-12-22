{{-- TI2-181: the asset's department as one row of a details list (<dl>); any asset page can include it with $department, the department's name or null. --}}
<div><dt>{{ trans('hams/departments.department') }}</dt><dd>{{ $department ?: '—' }}</dd></div>
