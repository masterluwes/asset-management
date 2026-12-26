<script>
        window.hamsSession = {{ Illuminate\Support\Js::from([
            'role' => $hamsRole,
            'home' => route('hams.workspace'),
            'managed' => (bool) request()->attributes->get('hamsManaged'),
            /* Signed in, the menu shows only these built pages for the role, after the workspace home. */
            'links' => $hamsRole === 'system' ? array_filter([
                'profile' => auth()->user()->hamsRole() ? route('hams.account.show') : route('profile'),
                'properties' => route('hams.properties.index'),
                'provisioning' => route('hams.properties.create'),
                'admins' => auth()->user()->can('manage-property-access') ? route('hams.access.index') : null,
                'assetTypes' => route('hams.asset-types.index'),
                'audit' => route('hams.history.index'),
            ]) : (request()->attributes->get('hamsManaged') ? array_filter([
                'calendar' => route('hams.calendar'),
                'profile' => auth()->user()->hamsRole() ? route('hams.account.show') : route('profile'),
                'locations' => route('hams.locations.index'),
                'departments' => auth()->user()->hamsCan('manage_departments') ? route('hams.departments.index') : null,
                'assets' => $hamsRole === 'property' ? route('hams.assets.index') : null,
                'roomAssets' => auth()->user()->hasHamsAccess(['staff']) ? route('hams.assets.rooms') : null,
                'inspections' => auth()->user()->hamsCan('inspect_rooms') ? route('hams.inspections.index') : null,
                'users' => $hamsRole === 'property' && auth()->user()->can('manage-property-users') ? route('hams.users.index') : null,
                'reports' => $hamsRole === 'property' ? route('hams.assets.value') : null,
                'activity' => auth()->user()->hasHamsAccess(['property', 'staff', 'maintenance']) ? route('hams.history.index') : null,
            ]) : array_filter([
                'profile' => auth()->user()->hamsRole() ? route('hams.account.show') : route('profile'),
                'personalAssets' => route('view-assets'),
                'assets' => auth()->user()->can('index', \App\Models\Asset::class) ? route('hardware.index') : null,
                'locations' => auth()->user()->can('view', \App\Models\Location::class) ? route('locations.index') : null,
                'users' => auth()->user()->can('index', \App\Models\User::class) ? route('users.index') : null,
                'maintenance' => auth()->user()->can('index', \App\Models\Maintenance::class) ? route('maintenances.index') : null,
                'settings' => auth()->user()->isSuperUser() ? route('settings.index') : null,
            ])),
            // Rooms and assets in the top bar's search, and where a scanned label goes. Not for a Super Admin.
            'find' => $hamsRole !== 'system' && request()->attributes->get('hamsManaged') ? route('hams.assets.find') : null,
            'name' => auth()->user()->display_name ?: auth()->user()->getFullNameAttribute(),
            // Shown on the sidebar's property card; null for a Super Admin, who works across properties.
            'property' => optional(auth()->user()->companies()->whereNotNull('property_code')->first(['companies.name', 'companies.property_code']),
                fn ($hotel) => $hotel->name.' · '.$hotel->property_code),
            'logout' => route('logout.post'),
            'csrf' => csrf_token(),
        ]) }};
    </script>
