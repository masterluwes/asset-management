<script>
        window.hamsSession = {{ Illuminate\Support\Js::from([
            'role' => $hamsRole,
            'home' => route('hams.workspace'),
            'managed' => (bool) request()->attributes->get('hamsManaged'),
            'links' => $hamsRole === 'system' ? [
                'profile' => auth()->user()->hamsRole() ? route('hams.account.show') : route('profile'),
                'properties' => route('hams.properties.index'),
                'provisioning' => route('hams.properties.index').'#create',
            ] : (request()->attributes->get('hamsManaged') ? array_filter([
                'profile' => auth()->user()->hamsRole() ? route('hams.account.show') : route('profile'),
                'locations' => route('hams.locations.index'),
                'assets' => $hamsRole === 'property' ? route('hams.assets.index') : null,
                'roomAssets' => $hamsRole === 'staff' ? route('hams.assets.rooms') : null,
                'inspections' => in_array($hamsRole, ['property', 'staff'], true) ? route('hams.inspections.index') : null,
            ]) : array_filter([
                'profile' => auth()->user()->hamsRole() ? route('hams.account.show') : route('profile'),
                'personalAssets' => route('view-assets'),
                'assets' => auth()->user()->can('index', \App\Models\Asset::class) ? route('hardware.index') : null,
                'locations' => auth()->user()->can('view', \App\Models\Location::class) ? route('locations.index') : null,
                'users' => auth()->user()->can('index', \App\Models\User::class) ? route('users.index') : null,
                'maintenance' => auth()->user()->can('index', \App\Models\Maintenance::class) ? route('maintenances.index') : null,
                'settings' => auth()->user()->isSuperUser() ? route('settings.index') : null,
            ])),
            'name' => auth()->user()->display_name ?: auth()->user()->getFullNameAttribute(),
            // Shown on the sidebar's property card; null for a Super Admin, who works across properties.
            'property' => optional(auth()->user()->companies()->whereNotNull('property_code')->first(['companies.name', 'companies.property_code']),
                fn ($hotel) => $hotel->name.' · '.$hotel->property_code),
            'logout' => route('logout.post'),
            'csrf' => csrf_token(),
        ]) }};
    </script>
