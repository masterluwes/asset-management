@if ($properties->isEmpty())
    <div class="empty"><strong>No properties found</strong></div>
@else
    <table class="sample-table">
        <thead><tr><th>Property</th><th>Code</th><th>Status</th><th>Last updated</th></tr></thead>
        <tbody>
        @foreach ($properties as $row)
            <tr>
                <td data-label="Property"><a href="{{ route('hams.properties.show', $row->id) }}">{{ $row->name }}</a></td>
                <td data-label="Code">{{ $row->property_code }}</td>
                <td data-label="Status"><span class="inventory-condition" data-working="{{ $row->property_active ? 'true' : 'false' }}">{{ $row->property_active ? 'Active' : 'Inactive' }}</span></td>
                <td data-label="Last updated">{{ \App\Helpers\HamsTime::dateTime($row->updated_at) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
