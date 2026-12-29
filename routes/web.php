<?php

use App\Actions\Breadcrumbs\BuildAcceptanceBreadcrumbs;
use App\Http\Controllers\Account;
use App\Http\Controllers\ActionlogController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\BulkCategoriesController;
use App\Http\Controllers\BulkCompaniesController;
use App\Http\Controllers\BulkDepartmentsController;
use App\Http\Controllers\BulkDepreciationsController;
use App\Http\Controllers\BulkMaintenanceTypesController;
use App\Http\Controllers\BulkManufacturersController;
use App\Http\Controllers\BulkStatuslabelsController;
use App\Http\Controllers\BulkSuppliersController;
use App\Http\Controllers\CategoriesController;
use App\Http\Controllers\CompaniesController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentsController;
use App\Http\Controllers\DepreciationsController;
use App\Http\Controllers\GroupsController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LabelsController;
use App\Http\Controllers\MaintenanceTypesController;
use App\Http\Controllers\ManufacturersController;
use App\Http\Controllers\ModalController;
use App\Http\Controllers\NotesController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\Reports\CustomComponentReportController;
use App\Http\Controllers\Reports\CustomConsumableReportController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ReportTemplatesController;
use App\Http\Controllers\Settings\McpSettingsController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\StatuslabelsController;
use App\Http\Controllers\StorageProxyController;
use App\Http\Controllers\SuppliersController;
use App\Http\Controllers\SyncAdapterController;
use App\Http\Controllers\UnacceptedAcceptancesController;
use App\Http\Controllers\UploadedFilesController;
use App\Http\Controllers\Users\PropertyAccessController;
use App\Http\Controllers\Users\PropertyUsersController;
use App\Http\Controllers\Users\RoleRightsController;
use App\Http\Controllers\ViewAssetsController;
use App\Livewire\Importer;
use App\Models\MaintenanceType;
use App\Models\ReportTemplate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tabuna\Breadcrumbs\Trail;

/*
 * Gate Passport's default personal-access-token routes
 * behind the same self.api permission that protects Snipe-IT's own
 * /account/api and /api/v1/account/personal-access-tokens surfaces.
 *
 * These three routes are auto-registered by PassportServiceProvider
 * with only `web, auth:web` middleware, which meant any user with a
 * valid session cookie could POST here and mint a long-lived bearer
 * token even if an admin had revoked their self.api permission.
 *
 * Snipe-IT's routes/web.php loads before Passport's package service
 * provider boots, so these registrations win route resolution over
 * the Passport originals (FIFO). Requests are forwarded to the same
 * PersonalAccessTokenController Passport would have used, so token
 * shape and behavior are unchanged for users who ARE authorized.
 */
Route::middleware(['web', 'auth', 'can:self.api'])->prefix('oauth')->group(function () {
    Route::get('personal-access-tokens', [\Laravel\Passport\Http\Controllers\PersonalAccessTokenController::class, 'forUser'])
        ->name('passport.personal.tokens.index');
    Route::post('personal-access-tokens', [\Laravel\Passport\Http\Controllers\PersonalAccessTokenController::class, 'store'])
        ->name('passport.personal.tokens.store');
    Route::delete('personal-access-tokens/{token_id}', [\Laravel\Passport\Http\Controllers\PersonalAccessTokenController::class, 'destroy'])
        ->name('passport.personal.tokens.destroy');
});

/*
 * Gate Passport's default OAuth-client management routes behind the
 * superuser check that already protects Snipe-IT's own
 * /admin/oauth surfaces (see the /admin group below,
 * middleware ['auth', 'can:superuser']).
 *
 * These four routes were auto-registered by PassportServiceProvider
 * with only `web, auth:web` middleware, so any user with a valid
 * session cookie could POST /oauth/clients with an attacker-controlled
 * redirect URI. If a phished admin then approved the resulting
 * consent screen, the attacker exchanged the auth code for a
 * long-lived bearer token carrying the admin's full API permissions.
 *
 * Same FIFO route-precedence trick as the personal-access-tokens
 * override above: routes/web.php loads before the Passport package
 * service provider boots, so these gated registrations win over the
 * package originals.
 */
Route::middleware(['web', 'auth', 'can:superuser'])->prefix('oauth')->group(function () {
    Route::get('clients', [\Laravel\Passport\Http\Controllers\ClientController::class, 'forUser'])
        ->name('passport.clients.index');
    Route::post('clients', [\Laravel\Passport\Http\Controllers\ClientController::class, 'store'])
        ->name('passport.clients.store');
    Route::put('clients/{client_id}', [\Laravel\Passport\Http\Controllers\ClientController::class, 'update'])
        ->name('passport.clients.update');
    Route::delete('clients/{client_id}', [\Laravel\Passport\Http\Controllers\ClientController::class, 'destroy'])
        ->name('passport.clients.destroy');

    // MCP OAuth client approve/reject actions. The pending-clients
    // list renders inside the shared OAuth Clients tab at /admin/oauth
    // above the general client table. Trusted-list textareas live on
    // the API Request Filtering tab in the same form as the user-agent
    // filters, so both batches of settings save together via
    // postApiRequestFilters. Only the per-client state transitions
    // live here as their own routes.
    Route::post('mcp/clients/{client}/approve', [McpSettingsController::class, 'approve'])
        ->name('settings.oauth.mcp.clients.approve');

    Route::post('mcp/clients/{client}/reject', [McpSettingsController::class, 'reject'])
        ->name('settings.oauth.mcp.clients.reject');
});

Route::group(['middleware' => 'auth'], function () {
    /*
    * Calendar (unified view across every HasCalendarEvents source).
    * Companion API endpoint lives at /api/v1/calendar/events.
    */
    Route::get('calendar', [App\Http\Controllers\CalendarEventsController::class, 'index'])
        ->name('calendar.index')
        ->breadcrumbs(fn (Tabuna\Breadcrumbs\Trail $trail) => $trail->parent('home')
            ->push(trans('general.calendar'), route('calendar.index'))
        );

    /*
    * Companies
    */
    Route::resource('companies', CompaniesController::class, [
        'parameters' => ['company' => 'company_id'],
    ]);

    Route::post('companies/bulk/delete', [BulkCompaniesController::class, 'destroy'])->name('companies.bulk.delete');

    /*
    * Categories
    */
    Route::resource('categories', CategoriesController::class, [
        'parameters' => ['category' => 'category_id'],
    ]);

    Route::post('categories/bulk/delete', [BulkCategoriesController::class, 'destroy'])->name('categories.bulk.delete');

    Route::post('categories/bulk/edit', [BulkCategoriesController::class, 'edit'])
        ->name('categories.bulk.edit')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('categories.index', route('categories.index'))
            ->push(trans('general.bulk_edit'), route('categories.index')));

    Route::post('categories/bulk/save', [BulkCategoriesController::class, 'update'])->name('categories.bulk.save');

    /*
    * Labels
    */
    Route::get(
        'labels/{labelName}',
        [LabelsController::class, 'show']
    )->where('labelName', '.*')->name('labels.show');

    /*
    * Manufacturers
    */

    Route::group(['prefix' => 'manufacturers', 'middleware' => ['auth']], function () {
        Route::post('{manufacturers_id}/restore', [ManufacturersController::class, 'restore'])->name('restore/manufacturer');
        Route::post('seed', [ManufacturersController::class, 'seed'])->name('manufacturers.seed');

    });

    Route::resource('manufacturers', ManufacturersController::class);

    Route::post('manufacturers/bulk/delete', [BulkManufacturersController::class, 'destroy'])->name('manufacturers.bulk.delete');

    /*
    * Suppliers
    */
    Route::resource('suppliers', SuppliersController::class);

    Route::post('suppliers/bulk/delete', [BulkSuppliersController::class, 'destroy'])->name('suppliers.bulk.delete');

    /*
    * Maintenance Types
    *
    * Expanded from a Route::resource so per-route breadcrumbs can hang
    * off each GET action. The four GET routes get an explicit
    * ->breadcrumbs(); the write routes (POST / PUT / PATCH / DELETE)
    * don't render a page and don't need trails. Route names match what
    * Route::resource('maintenance-types', ...) would have generated so
    * every existing route() lookup keeps working.
    */
    Route::get('maintenance-types', [MaintenanceTypesController::class, 'index'])
        ->name('maintenance-types.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('maintenances.index')
            ->push(trans('admin/maintenance_types/general.maintenance_types'), route('maintenance-types.index'))
        );

    Route::get('maintenance-types/create', [MaintenanceTypesController::class, 'create'])
        ->name('maintenance-types.create')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('maintenance-types.index')
            ->push(trans('admin/maintenance_types/general.create'))
        );

    Route::post('maintenance-types', [MaintenanceTypesController::class, 'store'])
        ->name('maintenance-types.store');

    Route::get('maintenance-types/{maintenance_type}', [MaintenanceTypesController::class, 'show'])
        ->name('maintenance-types.show')
        ->breadcrumbs(fn (Trail $trail, MaintenanceType $maintenanceType) => $trail->parent('maintenance-types.index')
            ->push($maintenanceType->name, route('maintenance-types.show', $maintenanceType))
        );

    Route::get('maintenance-types/{maintenance_type}/edit', [MaintenanceTypesController::class, 'edit'])
        ->name('maintenance-types.edit')
        ->breadcrumbs(fn (Trail $trail, MaintenanceType $maintenanceType) => $trail->parent('maintenance-types.show', $maintenanceType)
            ->push(trans('admin/maintenance_types/general.update'))
        );

    Route::put('maintenance-types/{maintenance_type}', [MaintenanceTypesController::class, 'update'])
        ->name('maintenance-types.update');

    Route::patch('maintenance-types/{maintenance_type}', [MaintenanceTypesController::class, 'update']);

    Route::delete('maintenance-types/{maintenance_type}', [MaintenanceTypesController::class, 'destroy'])
        ->name('maintenance-types.destroy');

    Route::post('maintenance-types/bulk/delete', [BulkMaintenanceTypesController::class, 'destroy'])
        ->name('maintenance-types.bulk.delete');

    /*
    * Depreciations
     */
    Route::resource('depreciations', DepreciationsController::class);

    Route::post('depreciations/bulk/delete', [BulkDepreciationsController::class, 'destroy'])->name('depreciations.bulk.delete');

    /*
    * Status Labels
     */
    Route::resource('statuslabels', StatuslabelsController::class);

    Route::post('statuslabels/bulk/delete', [BulkStatuslabelsController::class, 'destroy'])->name('statuslabels.bulk.delete');

    /*
    * Departments
    */
    Route::resource('departments', DepartmentsController::class);

    Route::post('departments/bulk/delete', [BulkDepartmentsController::class, 'destroy'])->name('departments.bulk.delete');
});

/*
|
|--------------------------------------------------------------------------
| Re-Usable Modal Dialog routes.
|--------------------------------------------------------------------------
|
| Routes for various modal dialogs to interstitially create various things
|
*/

Route::group(['middleware' => 'auth', 'prefix' => 'modals'], function () {
    Route::get('{type}/{itemId?}', [ModalController::class, 'show'])->name('modal.show');
});

/*
|--------------------------------------------------------------------------
| Log Routes
|--------------------------------------------------------------------------
|
| Register all the admin routes.
|
*/

Route::group(['middleware' => 'auth'], function () {
    Route::get(
        'display-sig/{filename}',
        [ActionlogController::class, 'displaySig']
    )->name('log.signature.view');
    Route::get(
        'stored-eula-file/{filename}',
        [ActionlogController::class, 'getStoredEula']
    )->name('log.storedeula.download');
});

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
|
| Register all the admin routes.
|
*/

Route::group(['prefix' => 'admin', 'middleware' => ['auth', 'can:superuser']], function () {

    Route::get('settings', [SettingsController::class, 'getSettings'])
        ->name('settings.general.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.general_title'), route('settings.general.index')));

    Route::post('settings', [SettingsController::class, 'postSettings'])
        ->name('settings.general.save');

    Route::get('settings/location-scoping-report.csv', [SettingsController::class, 'downloadLocationScopingReport'])
        ->name('settings.general.location_scoping_report');

    Route::get('branding', [SettingsController::class, 'getBranding'])
        ->name('settings.branding.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.branding_title'), route('settings.branding.index')));

    Route::post('branding', [SettingsController::class, 'postBranding'])
        ->name('settings.branding.save');

    Route::get('security', [SettingsController::class, 'getSecurity'])
        ->name('settings.security.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.security_title'), route('settings.security.index')));

    Route::post('security', [SettingsController::class, 'postSecurity'])
        ->name('settings.security.save');

    Route::get('localization', [SettingsController::class, 'getLocalization'])
        ->name('settings.localization.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.localization_title'), route('settings.localization.index')));

    Route::post('localization', [SettingsController::class, 'postLocalization'])
        ->name('settings.localization.save');

    Route::get('notifications', [SettingsController::class, 'getAlerts'])
        ->name('settings.alerts.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.alert_title'), route('settings.alerts.index')));

    Route::post('notifications', [SettingsController::class, 'postAlerts'])
        ->name('settings.alerts.save');

    Route::get('integrations', [SettingsController::class, 'getIntegrations'])
        ->name('settings.integrations.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.webhook_title'), route('settings.integrations.index')));

    Route::get('adapters', [SyncAdapterController::class, 'getAdapters'])
        ->name('settings.adapters.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/sync_adapters.title'), route('settings.adapters.index')));

    Route::post('adapters', [SyncAdapterController::class, 'postCreateAdapterInstance'])
        ->name('settings.adapters.create');

    Route::post('adapters/{instance}', [SyncAdapterController::class, 'postAdapterConfig'])
        ->name('settings.adapters.save')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/sync', [SyncAdapterController::class, 'postAdapterSync'])
        ->name('settings.adapters.sync')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/push', [SyncAdapterController::class, 'postAdapterPush'])
        ->name('settings.adapters.push')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/refresh-groups', [SyncAdapterController::class, 'postAdapterRefreshGroups'])
        ->name('settings.adapters.refresh_groups')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/refresh-sites', [SyncAdapterController::class, 'postAdapterRefreshSites'])
        ->name('settings.adapters.refresh_sites')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/refresh-custom-fields', [SyncAdapterController::class, 'postAdapterRefreshCustomFields'])
        ->name('settings.adapters.refresh_custom_fields')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/clone', [SyncAdapterController::class, 'postCloneAdapterInstance'])
        ->name('settings.adapters.clone')
        ->missing(fn () => abort(404));

    Route::delete('adapters/{instance}', [SyncAdapterController::class, 'deleteAdapterInstance'])
        ->name('settings.adapters.destroy')
        ->missing(fn () => abort(404));

    // One-time download of the per-run log flashed from Sync Now /
    // Push Now. Token comes from session('sync_run_log_token') and
    // the cache entry is deleted after a successful download.
    Route::get('adapters/sync-log/{token}', [SyncAdapterController::class, 'downloadSyncRunLog'])
        ->name('settings.adapters.sync_log.download')
        ->where('token', '[A-Za-z0-9]+');

    // AJAX diagnostic endpoints under the composed-notes section of
    // each adapter's config form. All three return JSON with an
    // 'output' field containing the captured sync-adapters log text,
    // plus per-endpoint payload specifics.
    Route::post('adapters/{instance}/preview-push-payload', [SyncAdapterController::class, 'postPreviewPushPayload'])
        ->name('settings.adapters.preview_push_payload')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/test-1-push', [SyncAdapterController::class, 'postTest1Push'])
        ->name('settings.adapters.test_1_push')
        ->missing(fn () => abort(404));

    Route::post('adapters/{instance}/test-1-pull', [SyncAdapterController::class, 'postTest1Pull'])
        ->name('settings.adapters.test_1_pull')
        ->missing(fn () => abort(404));

    Route::get('asset_tags', [SettingsController::class, 'getAssetTags'])
        ->name('settings.asset_tags.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.asset_tag_title'), route('settings.asset_tags.index')));

    Route::post('asset_tags', [SettingsController::class, 'postAssetTags'])
        ->name('settings.asset_tags.save');

    Route::get('labels', [SettingsController::class, 'getLabels'])
        ->name('settings.labels.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.labels_title'), route('settings.labels.index')));
    Route::get('labels/customizer-preview/{labelName}', [LabelsController::class, 'customLabelPreview']
    )->where('labelName', '.*')->name('labels.customizer-preview');

    Route::post('labels', [SettingsController::class, 'postLabels'])
        ->name('settings.labels.save');

    Route::get('/settings/labels/create', [LabelsController::class, 'create'])
        ->name('settings.labels.create')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.labels.index')
            ->push(ucfirst(trans('general.create')), route('settings.labels.create')));
    Route::get('/settings/labels/{label}/edit', [LabelsController::class, 'edit'])
        ->name('settings.labels.edit')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.labels.index')
            ->push(ucfirst(trans('general.edit')), route('settings.labels.edit', request()->route('label'))));
    Route::post('/settings/labels', [LabelsController::class, 'store'])
        ->name('settings.labels.store');
    Route::put('/settings/labels/{label}', [LabelsController::class, 'update'])
        ->name('settings.labels.update');
    Route::delete('settings/labels/{label}', [LabelsController::class, 'destroy'])
        ->name('settings.labels.destroy');

    Route::get('ldap', [SettingsController::class, 'getLdapSettings'])
        ->name('settings.ldap.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.ldap_ad'), route('settings.ldap.index')));

    Route::post('ldap', [SettingsController::class, 'postLdapSettings'])
        ->name('settings.ldap.save');

    // Livewire wizard version of the LDAP settings screen. Lives at its
    // own URL for now; the legacy form stays in place until the wizard
    // has been tested end-to-end.
    Route::view('ldap-wizard', 'settings.ldap-wizard')
        ->name('settings.ldap.wizard')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.ldap_ad'), route('settings.ldap.wizard')));

    Route::get('phpinfo', [SettingsController::class, 'getPhpInfo'])
        ->name('settings.phpinfo.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.php_info'), route('settings.phpinfo.index')));

    Route::get('oauth', [SettingsController::class, 'api'])
        ->name('settings.oauth.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.oauth'), route('settings.oauth.index')));

    Route::post('oauth/request-filters', [SettingsController::class, 'postApiRequestFilters'])
        ->name('settings.oauth.request_filters.save');

    Route::post('oauth/tokens/{token}/revoke', [SettingsController::class, 'revokePersonalAccessToken'])
        ->name('settings.oauth.tokens.revoke');

    Route::post('oauth/tokens/{token}/unrevoke', [SettingsController::class, 'unrevokePersonalAccessToken'])
        ->name('settings.oauth.tokens.unrevoke');

    Route::post('oauth/clients/{client}/revoke', [SettingsController::class, 'revokeOAuthClient'])
        ->name('settings.oauth.clients.revoke');

    Route::post('oauth/clients/{client}/unrevoke', [SettingsController::class, 'unrevokeOAuthClient'])
        ->name('settings.oauth.clients.unrevoke');

    Route::get('google', [SettingsController::class, 'getGoogleLoginSettings'])
        ->name('settings.google.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.google_login'), route('settings.google.index')));

    Route::post('google', [SettingsController::class, 'postGoogleLoginSettings'])
        ->name('settings.google.save');

    Route::get('purge', [SettingsController::class, 'getPurge'])
        ->name('settings.purge.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.purge'), route('settings.purge.index')));

    Route::post('purge', [SettingsController::class, 'postPurge'])
        ->name('settings.purge.save');

    Route::get('login-attempts', [SettingsController::class, 'getLoginAttempts'])
        ->name('settings.logins.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.login'), route('settings.logins.index')));

    // SAML
    Route::get('/saml', [SettingsController::class, 'getSamlSettings'])
        ->name('settings.saml.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push(trans('admin/settings/general.saml_title'), route('settings.saml.index')));

    Route::post('/saml', [SettingsController::class, 'postSamlSettings'])
        ->name('settings.saml.save');

    // Backups
    Route::group(['prefix' => 'backups', 'middleware' => 'auth'], function () {
        Route::get('download/{filename}',
            [SettingsController::class, 'downloadFile'])->name('settings.backups.download');

        Route::delete('delete/{filename}',
            [SettingsController::class, 'deleteFile'])->name('settings.backups.destroy');

        Route::post('/',
            [SettingsController::class, 'postBackups']
        )->name('settings.backups.create');

        Route::post('/restore/{filename}',
            [SettingsController::class, 'postRestore']
        )->name('settings.backups.restore');

        Route::post('/upload',
            [SettingsController::class, 'postUploadBackup']
        )->name('settings.backups.upload');

        // Handle redirect from after POST request from backup restore
        Route::get('/restore/{filename?}', function () {
            return redirect(route('settings.backups.index'));
        });

        Route::get('/', [SettingsController::class, 'getBackups'])
            ->name('settings.backups.index')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
                ->push(trans('admin/settings/general.backups'), route('settings.backups.index')));
    });

    Route::resource('groups', GroupsController::class);

    /**
     * This breadcrumb is repeated for groups in the BreadcrumbServiceProvider, since groups uses resource routes
     * and that servcie provider cannot see the breadcrumbs defined below
     */
    Route::get('/', [SettingsController::class, 'index'])
        ->name('settings.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.admin'), route('settings.index')));
});

/*
|--------------------------------------------------------------------------
| Importer Routes
|--------------------------------------------------------------------------
|
|
|
*/

Route::group(['prefix' => 'import', 'middleware' => ['auth']], function () {

    Route::get('download/{import}',
        [
            UploadedFilesController::class,
            'downloadImport',
        ]
    )->name('imports.download');

    Route::livewire('/', Importer::class)
        ->middleware('auth')
        ->name('imports.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.import'), route('imports.index')));

});

/*
|--------------------------------------------------------------------------
| Account Routes
|--------------------------------------------------------------------------
|
|
|
*/
Route::group(['prefix' => 'account', 'middleware' => ['auth']], function () {

    // Profile
    Route::get('profile', [ProfileController::class, 'getIndex'])
        ->name('profile')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.editprofile'), route('profile')));

    Route::post('profile', [ProfileController::class, 'postIndex'])
        ->name('profile.update');

    Route::get('menu', [ProfileController::class, 'getMenuState'])
        ->name('account.menuprefs');

    Route::get('password', [ProfileController::class, 'password'])
        ->name('account.password.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.profile'), route('account'))
            ->push(trans('general.changepassword'), route('account.password.index')));

    Route::post('password', [ProfileController::class, 'passwordSave'])
        ->name('account.password.update');

    Route::get('api', [ProfileController::class, 'api'])
        ->name('user.api')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.profile'), route('account'))
            ->push(trans('general.manage_api_keys'), route('user.api')));

    // View Assets
    Route::get('view-assets', [ViewAssetsController::class, 'getIndex'])
        ->name('view-assets')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.profile'), route('account'))
            ->push(trans('general.viewassets'), route('view-assets')));

    Route::get('requested', [ViewAssetsController::class, 'getRequestedAssets'])
        ->name('account.requested')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.profile'), route('account'))
            ->push(trans('general.requested_assets_menu'), route('account.requested')));

    Route::get(
        'requestable', [ViewAssetsController::class, 'getRequestableIndex'])
        ->name('account.requestable')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.requestable_items'), route('account.requestable')));

    // Legacy /account/requestable-assets URL. Now covers every
    // requestable item type (accessories, consumables, components,
    // licenses, models), not just assets - route + name moved to
    // /account/requestable. 301 keeps external bookmarks working.
    Route::redirect('requestable-assets', '/account/requestable', 301);

    Route::post('request-asset/{asset}', [ViewAssetsController::class, 'store'])
        ->name('account.request-asset');

    Route::post('request-asset/{asset}/cancel', [ViewAssetsController::class, 'destroy'])
        ->name('account.request-asset.cancel');

    // Accepts POST (from the /account/requestable request-item form)
    // AND DELETE (from the shared dataConfirmModal on /requests
    // where the admin cancel-request button pipes through the same
    // handler as every other delete confirmation flow). Same
    // controller for both - the request itself is idempotent so the
    // verb choice is a wiring convenience.
    //
    // Optional requestingUser segment carries the target user id
    // when an admin is canceling on behalf of someone else.
    // Omitted / equal to auth id → self-cancel. Distinct id →
    // admin-cancel, re-authorized server-side against the caller's
    // admin role. The old cancel_by_admin flag was dropped from the
    // URL since the same information falls out of that comparison
    // (see getRequestItem for the inference).
    Route::match(['post', 'delete'], 'request/{itemType}/{itemId}/{requestingUser?}', [ViewAssetsController::class, 'getRequestItem'])
        ->name('account/request-item')
        ->where('itemType', 'asset|asset_model|accessory|consumable|component|license');

    Route::get(
        'display-sig/{filename}',
        [ProfileController::class, 'displaySig']
    )->name('profile.signature.view');

    Route::get(
        'stored-eula-file/{filename}',
        [ProfileController::class, 'getStoredEula']
    )->name('profile.storedeula.download');

    // Account Dashboard
    Route::get('/', [ViewAssetsController::class, 'getIndex'])
        ->name('account');

    Route::get('accept', [Account\AcceptanceController::class, 'index'])
        ->name('account.accept')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.profile'), route('account'))
            ->push(trans('general.accept_items'), route('account.accept')));

    Route::get('accept/{acceptance}', [Account\AcceptanceController::class, 'create'])
        ->name('account.accept.item')
        ->breadcrumbs(fn (Trail $trail, mixed $acceptance) => BuildAcceptanceBreadcrumbs::forAcceptance($trail, $acceptance));

    Route::post('accept/{acceptance}', [Account\AcceptanceController::class, 'store'])
        ->name('account.store-acceptance');

    Route::get(
        'print',
        [
            ProfileController::class,
            'printInventory',
        ]
    )->name('profile.print');

    Route::post(
        'email',
        [
            ProfileController::class,
            'emailAssetList',
        ]
    )->name('profile.email_assets');

});

Route::group(['middleware' => ['auth']], function () {
    Route::post('notes', [NotesController::class, 'store'])->name('notes.store');
});

// Admin queue of open checkout requests across every requestable
// item type (assets, accessories, consumables, components, licenses,
// models). Lived under /hardware/requested back when only assets
// could be requested; moved here now that the queue is polymorphic.
// The legacy /hardware/requested URL still 301s here for existing
// bookmarks (see routes/web/hardware.php). Controller method still
// lives on AssetsController for now; move to a dedicated
// RequestsController when the surrounding request-workflow refactor
// lands.
Route::group(['middleware' => ['auth']], function () {
    Route::get('requests', [\App\Http\Controllers\Assets\AssetsController::class, 'getRequestedIndex'])
        ->name('requests.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.pending_requests'), route('requests.index'))
        );

    Route::post('requests/bulk-cancel', [\App\Http\Controllers\Assets\AssetsController::class, 'bulkCancelRequests'])
        ->name('requests.bulk-cancel');
});

Route::group(['prefix' => 'reports', 'middleware' => ['auth']], function () {

    Route::get('/', [ReportsController::class, 'index'])
        ->name('reports.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index')));

    Route::get('audit', [ReportsController::class, 'audit'])
        ->name('reports.audit')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index'))
            ->push(trans('general.audit_report'), route('reports.audit')));

    Route::get(
        'depreciation', [ReportsController::class, 'getDeprecationReport'])
        ->name('reports/depreciation')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index'))
            ->push(trans('general.depreciation_report'), route('reports/depreciation')));

    // Is this still used??
    Route::get(
        'export/depreciation', [ReportsController::class, 'exportDeprecationReport'])
        ->name('reports/export/depreciation')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index'))
            ->push(trans('general.depreciation_report'), route('reports.audit')));

    Route::get(
        'maintenances', [ReportsController::class, 'getMaintenancesReport'])
        ->name('ui.reports.maintenances')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index'))
            ->push(trans('general.asset_maintenance_report'), route('ui.reports.maintenances')));

    // Is this still used?
    Route::get('export/maintenances', [ReportsController::class, 'exportMaintenancesReport'])
        ->name('reports/export/maintenances')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index'))
            ->push(trans('general.asset_maintenance_report'), route('reports/export/maintenances')));

    Route::get('licenses', [ReportsController::class, 'getLicenseReport'])
        ->name('reports/licenses')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index'))
            ->push(trans('general.license_report'), route('reports/licenses')));

    // @TODO this should be a GET?
    Route::get('export/licenses', [ReportsController::class, 'exportLicenseReport'])
        ->name('reports/export/licenses');

    Route::get('accessories', [ReportsController::class, 'getAccessoryReport'])
        ->name('reports/accessories')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('general.reports'), route('reports.index'))
            ->push(trans('general.accessory_report'), route('reports/accessories')));

    Route::get('export/accessories', [ReportsController::class, 'exportAccessoryReport'])
        ->name('reports/export/accessories');

    Route::group(['prefix' => 'custom'], function () {
        Route::get('/', [ReportsController::class, 'getCustomReport'])
            ->name('reports/custom')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
                ->push(trans('general.reports'), route('reports.index'))
                ->push(trans('general.custom_report'), route('reports/custom')));

        Route::post('/', [ReportsController::class, 'postCustom'])
            ->name('reports.post-custom');

        Route::get('component', [CustomComponentReportController::class, 'show'])
            ->name('reports.custom.component')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
                ->push(trans('general.reports'), route('reports.index'))
                ->push(trans('general.custom_component_report'), route('reports.custom.component')));

        Route::post('component', [CustomComponentReportController::class, 'run'])
            ->name('reports.custom.component.run');

        Route::get('consumable', [CustomConsumableReportController::class, 'show'])
            ->name('reports.custom.consumable')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
                ->push(trans('general.reports'), route('reports.index'))
                ->push(trans('general.custom_consumable_report'), route('reports.custom.consumable')));

        Route::post('consumable', [CustomConsumableReportController::class, 'run'])
            ->name('reports.custom.consumable.run');
    });

    Route::prefix('templates')
        ->group(function () {

            Route::post('/', [ReportTemplatesController::class, 'store'])
                ->name('report-templates.store');

            // The breadcrumb on this is a little odd for now since we don't have a template index
            Route::get('/{reportTemplate}', [ReportTemplatesController::class, 'show'])
                ->name('report-templates.show')
                ->breadcrumbs(function (Trail $trail, ReportTemplate $reportTemplate) {
                    // 'asset' folds into the default since it maps to the
                    // same breadcrumb parent. Component / consumable have
                    // their own custom-report parents.
                    $parent = match ($reportTemplate->type) {
                        'component' => 'reports.custom.component',
                        'consumable' => 'reports.custom.consumable',
                        default => 'reports/custom',
                    };

                    return $trail->parent($parent)
                        ->push($reportTemplate->name, null);
                });

            Route::get('/{reportTemplate}/edit', [ReportTemplatesController::class, 'edit'])
                ->name('report-templates.edit')
                ->breadcrumbs(function (Trail $trail, ReportTemplate $reportTemplate) {
                    // 'asset' folds into the default since it maps to the
                    // same breadcrumb parent. Component / consumable have
                    // their own custom-report parents.
                    $parent = match ($reportTemplate->type) {
                        'component' => 'reports.custom.component',
                        'consumable' => 'reports.custom.consumable',
                        default => 'reports/custom',
                    };

                    return $trail->parent($parent)
                        ->push($reportTemplate->name, route('report-templates.show', $reportTemplate))
                        ->push(trans('general.update'), '');
                });

            Route::post('/{reportTemplate}', [ReportTemplatesController::class, 'update'])
                ->name('report-templates.update');

            Route::delete('/{reportTemplate}', [ReportTemplatesController::class, 'destroy'])
                ->name('report-templates.destroy');
        });

    Route::get(
        'activity', [ReportsController::class, 'getActivityReport'])
        ->name('reports.activity')
        // Scoped viewers reach this page through the dashboard Recent
        // Activity widget's View-all button but do not hold reports.view,
        // so a "Reports" middle crumb linking to reports.index would 403
        // on click. Emit it only when the caller can reach reports.index.
        // Trail has no ->when() helper, so use a plain if inside a
        // multi-line closure.
        ->breadcrumbs(function (Trail $trail) {
            $trail->parent('home');
            if (Gate::allows('reports.view')) {
                $trail->push(trans('general.reports'), route('reports.index'));
            }
            $trail->push(trans('general.activity_report'), route('reports.activity'));

            return $trail;
        });

    Route::post('activity', [ReportsController::class, 'postActivityReport'])
        ->name('reports.activity.post');

    // Old /reports/unaccepted_assets* URLs. The surface moved out of
    // reports in v8.9 because the actions (reminder sends, deletes)
    // belong behind a checkout-shaped grant, not reports.view. Keep
    // 301s on the old URLs so external bookmarks and the console
    // command docs don't break.
    Route::redirect('unaccepted_assets', '/unaccepted-acceptances', 301);
    Route::redirect('unaccepted_assets/deleted', '/unaccepted-acceptances?deleted=deleted', 301);

});

Route::middleware(['auth'])->group(function () {
    Route::get('unaccepted-acceptances', [UnacceptedAcceptancesController::class, 'index'])
        ->name('unaccepted-acceptances.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
            ->push(trans('general.unaccepted_asset_report'), route('unaccepted-acceptances.index'))
        );

    Route::post('unaccepted-acceptances/send-reminder', [UnacceptedAcceptancesController::class, 'sendReminder'])
        ->name('unaccepted-acceptances.send-reminder');

    Route::post('unaccepted-acceptances/bulk-send-reminders', [UnacceptedAcceptancesController::class, 'bulkSendReminders'])
        ->name('unaccepted-acceptances.bulk-send-reminders');

    Route::delete('unaccepted-acceptances/{acceptanceId}', [UnacceptedAcceptancesController::class, 'destroy'])
        ->whereNumber('acceptanceId')
        ->name('unaccepted-acceptances.destroy');
});

Route::get(
    'auth/signin',
    [LoginController::class, 'legacyAuthRedirect']
);

/*
|--------------------------------------------------------------------------
| Setup Routes
|--------------------------------------------------------------------------
|
|
|
*/
Route::group(['prefix' => 'setup', 'middleware' => 'web'], function () {
    Route::get(
        'user',
        [SetupController::class, 'getSetupUser']
    )->name('setup.user');

    Route::post(
        'user',
        [SetupController::class, 'postSaveFirstAdmin']
    )->name('setup.user.save');

    Route::post(
        'migrate',
        [SetupController::class, 'SetupMigrate']
    )->name('setup.migrate');

    Route::get(
        'done',
        [SetupController::class, 'getSetupDone']
    )->name('setup.done');

    Route::get(
        'mailtest',
        [SettingsController::class, 'ajaxTestEmail']
    )->name('setup.mailtest');

    Route::get(
        '/',
        [SetupController::class, 'getSetupIndex']
    )->name('setup');
});

Route::group(['middleware' => 'web'], function () {

    Route::get(
        'login',
        [LoginController::class, 'showLoginForm']
    )->name('login');

    Route::post(
        'login',
        [LoginController::class, 'login']
    );

    Route::get(
        'two-factor-enroll',
        [LoginController::class, 'getTwoFactorEnroll']
    )->name('two-factor-enroll');

    Route::get(
        'two-factor',
        [LoginController::class, 'getTwoFactorAuth']
    )->name('two-factor');

    Route::post(
        'two-factor',
        [LoginController::class, 'postTwoFactorAuth']
    )->middleware('throttle:two_factor');

    Route::post(
        'password/email',
        [ForgotPasswordController::class, 'sendResetLinkEmail']
    )->name('password.email')->middleware('throttle:forgotten_password');

    Route::get(
        'password/reset',
        [ForgotPasswordController::class, 'showLinkRequestForm']
    )->name('password.request')->middleware('throttle:forgotten_password');

    Route::post(
        'password/reset',
        [ResetPasswordController::class, 'reset']
    )->name('password.update')->middleware('throttle:forgotten_password');

    Route::get(
        'password/reset/{token}',
        [ResetPasswordController::class, 'showResetForm']
    )->name('password.reset');

    Route::post(
        'password/email',
        [ForgotPasswordController::class, 'sendResetLinkEmail']
    )->name('password.email')->middleware('throttle:forgotten_password');

    // Socialite Google login
    Route::get('google', 'App\Http\Controllers\GoogleAuthController@redirectToGoogle')->name('google.redirect');
    Route::get('google/callback', 'App\Http\Controllers\GoogleAuthController@handleGoogleCallback')->name('google.callback');

    // need to keep GET /logout for SAML SLO
    Route::get(
        'logout',
        [LoginController::class, 'logout']
    )->name('logout.get');

    Route::post(
        'logout',
        [LoginController::class, 'logout']
    )->name('logout.post');

    /**
     * QR Code routes
     */
    Route::get('{object_type}/{id}/qr_code',
        [QrCodeController::class, 'show']
    )->name('qr_code/common')
        ->middleware('auth')
        ->where(['object_type' => 'accessories|assets|hardware|licenses|locations|models|companies|components|consumables|users']);

    /**
     * Uploaded files API routes
     */

    // Get a file
    Route::get('{object_type}/{id}/files/{file_id}',
        [
            UploadedFilesController::class,
            'show',
        ]
    )->name('ui.files.show')
        ->where(['object_type' => 'assets|audits|maintenances|hardware|models|users|locations|accessories|consumables|licenses|suppliers|components|companies|departments']);

    // Upload files(s)
    Route::post('{object_type}/{id}/files',
        [
            UploadedFilesController::class,
            'store',
        ]
    )->name('ui.files.store')
        ->where(['object_type' => 'assets|audits|maintenances|hardware|models|users|locations|accessories|consumables|licenses|suppliers|components|companies|departments']);

    // Delete files(s)
    Route::delete('{object_type}/{id}/files/{file_id}/delete',
        [
            UploadedFilesController::class,
            'destroy',
        ]
    )->name('ui.files.destroy')
        ->where(['object_type' => 'assets|maintenances|hardware|models|users|locations|accessories|consumables|licenses|suppliers|components|companies|departments']);
});

/*
|--------------------------------------------------------------------------
| Storage Proxy Route
|--------------------------------------------------------------------------
|
| When PUBLIC_S3_PROXY=true, public uploads (images, logos, avatars) are
| served through the application instead of directly from S3. This allows
| using a fully private S3 bucket for all storage.
|
*/
Route::get('storage-proxy/{path}', [StorageProxyController::class, 'show'])
    ->where('path', '.*')
    ->name('storage-proxy');

/**
 * Health check route - skip middleware
 */
Route::withoutMiddleware(['web'])->get(
    '/health',
    [HealthController::class, 'get']
)->name('health');

// Property management is for the Super Admin role (User::hamsRole() === 'system'); HamsPropertyAccess enforces it.
Route::middleware(['auth', 'throttle:hams'])->prefix('properties')->name('hams.properties.')
    ->controller(\App\Http\Controllers\HamsPropertyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('store');
        Route::get('create', 'create')->name('create');
        // Up to 18 digits: a longer id overflows the controller's int and crashed with a 500.
        Route::get('{property}', 'show')->where('property', '[0-9]{1,18}')->name('show');
        Route::patch('{property}', 'save')->where('property', '[0-9]{1,18}')->name('update');
        Route::post('{property}/invite', 'invite')->where('property', '[0-9]{1,18}')->middleware('throttle:hams-invites')->name('invite');
        Route::post('{property}/members/{member}/revoke', 'revoke')->where(['property' => '[0-9]{1,18}', 'member' => '[0-9]{1,18}'])->name('revoke');
    });

// Floors and rooms of the signed-in user's property; the controller enforces role and property.
// Ids are capped at 18 digits so a huge id is a 404, not a 500 from the int type hint.
Route::middleware(['auth', 'throttle:hams'])->prefix('floors-and-rooms')->name('hams.locations.')
    ->controller(\App\Http\Controllers\HamsLocationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('floors', 'storeFloor')->name('floors.store');
        Route::post('floors/several', 'storeFloors')->name('floors.several');
        Route::patch('floors/{floor}', 'updateFloor')->where('floor', '[0-9]{1,18}')->name('floors.update');
        Route::delete('floors/{floor}', 'destroyFloor')->where('floor', '[0-9]{1,18}')->name('floors.destroy');
        Route::get('rooms/create', 'createRoom')->name('rooms.create');
        Route::post('rooms', 'storeRoom')->name('rooms.store');
        Route::post('rooms/range', 'storeRange')->name('rooms.range');
        // The range preview is shown at this address too, so a refused form there comes back here with its errors.
        Route::get('rooms/range', 'createRange')->name('rooms.range.create');
        Route::post('rooms/type', 'setRoomTypes')->name('rooms.type');
        Route::get('rooms/change-type', 'changeType')->name('rooms.change-type');
        Route::get('rooms/{room}', 'showRoom')->where('room', '[0-9]{1,18}')->name('rooms.show');
        Route::post('rooms/{room}/none', 'markNone')->where('room', '[0-9]{1,18}')->name('rooms.none');
        Route::delete('rooms/{room}/none/{mark}', 'undoNone')->where(['room' => '[0-9]{1,18}', 'mark' => '[0-9]{1,18}'])->name('rooms.none.undo');
        Route::patch('rooms/{room}', 'updateRoom')->where('room', '[0-9]{1,18}')->name('rooms.update');
        Route::delete('rooms/{room}', 'destroyRoom')->where('room', '[0-9]{1,18}')->name('rooms.destroy');
    });

// Room types (classes in the code) of the property and what each holds (TI2-183).
Route::middleware(['auth', 'throttle:hams'])->prefix('floors-and-rooms/asset-list')->name('hams.locations.asset-list.')
    ->controller(\App\Http\Controllers\HamsAssetListController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('/', 'update')->name('update');
        Route::post('/', 'store')->name('store');
        Route::delete('{type}', 'destroy')->where('type', '[0-9]{1,18}')->name('destroy');
    });
Route::middleware(['auth', 'throttle:hams'])->prefix('floors-and-rooms/room-classes')->name('hams.locations.classes.')
    ->controller(\App\Http\Controllers\HamsRoomClassController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('starter', 'starter')->name('starter');
        Route::patch('{roomClass}', 'update')->where('roomClass', '[0-9]{1,18}')->name('update');
        Route::delete('{roomClass}', 'destroy')->where('roomClass', '[0-9]{1,18}')->name('destroy');
        Route::post('{roomClass}/items', 'setItem')->where('roomClass', '[0-9]{1,18}')->name('items');
        Route::get('{roomClass}/edit', 'edit')->where('roomClass', '[0-9]{1,18}')->name('edit');
        Route::put('{roomClass}/contents', 'saveContents')->where('roomClass', '[0-9]{1,18}')->name('contents');
        Route::post('{roomClass}/fill', 'fill')->where('roomClass', '[0-9]{1,18}')->name('fill');
    });
// Departments of the signed-in Property Admin's property (TI2-180); Snipe-IT's own pages keep /departments.
Route::middleware(['auth', 'throttle:hams'])->prefix('property-departments')->name('hams.departments.')
    ->controller(\App\Http\Controllers\HamsDepartmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('starter', 'starter')->name('starter');
        Route::patch('{department}', 'update')->where('department', '[0-9]{1,18}')->name('update');
        Route::patch('{department}/active', 'setActive')->where('department', '[0-9]{1,18}')->name('active');
    });

// Codes of the shared asset types (categories) for asset tags (TI2-180), kept by the Super Admin.
Route::middleware(['auth', 'throttle:hams'])->prefix('asset-types')->name('hams.asset-types.')
    ->controller(\App\Http\Controllers\HamsAssetTypeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::delete('models/{model}', 'destroyModel')->where('model', '[0-9]{1,18}')->name('models.destroy');
        Route::patch('/', 'update')->name('update');
    });

// The property's calendar: inspections, repairs, warranties and asset records by day. Snipe-IT's own page keeps /calendar.
Route::middleware(['auth', 'throttle:hams'])->get('property-calendar', [\App\Http\Controllers\HamsCalendarController::class, 'index'])->name('hams.calendar');

// The bell: alerts between Staff and Maintenance (TI2-45).
Route::middleware(['auth', 'throttle:hams'])->get('alerts', [\App\Http\Controllers\HamsAlertController::class, 'index'])->name('hams.alerts');

// My profile of any HAMS account (TI2-23): details, password, email and devices; the controller enforces the role.
Route::middleware(['auth', 'throttle:hams'])->prefix('my-profile')->name('hams.account.')
    ->controller(\App\Http\Controllers\HamsAccountController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::patch('/', 'updateProfile')->name('profile');
        Route::post('password', 'updatePassword')->name('password');
        Route::post('email', 'requestEmailChange')->name('email');
        Route::get('email/confirm', 'confirmEmailChange')->middleware('signed')->name('email.confirm');
        Route::delete('devices', 'signOutOtherDevices')->name('devices.others');
        Route::delete('devices/{device}', 'signOutDevice')->where('device', '[A-Za-z0-9]+')->name('devices.destroy');
    });

// Searchable asset list of the signed-in user's property; the controller enforces role and property.
Route::middleware(['auth', 'throttle:hams'])->get('asset-registry', [\App\Http\Controllers\HamsAssetController::class, 'index'])
    ->name('hams.assets.index');
Route::middleware(['auth', 'throttle:hams'])->get('asset-registry/register', [\App\Http\Controllers\HamsAssetController::class, 'create'])
    ->name('hams.assets.create');
Route::middleware(['auth', 'throttle:hams'])->post('asset-registry', [\App\Http\Controllers\HamsAssetController::class, 'store'])
    ->name('hams.assets.store');
// Registers what a room class holds in every room of that class (TI2-183).
Route::middleware(['auth', 'throttle:hams'])->get('asset-registry/register-by-room-class', [\App\Http\Controllers\HamsAssetController::class, 'createByClass'])
    ->name('hams.assets.create-by-class');
Route::middleware(['auth', 'throttle:hams'])->post('asset-registry/register-by-room-class', [\App\Http\Controllers\HamsAssetController::class, 'storeByClass'])
    ->name('hams.assets.store-by-class');
// What staff added during an inspection, for the Property Admin to check.
Route::middleware(['auth', 'throttle:hams'])->prefix('asset-registry/added-by-staff')->name('hams.assets.')->controller(\App\Http\Controllers\HamsFoundAssetController::class)->group(function () {
    Route::get('/', 'review')->name('added');
    Route::post('{found}/right', 'looksRight')->where('found', '[0-9]{1,18}')->name('added.right');
    Route::post('{found}/fix', 'fix')->where('found', '[0-9]{1,18}')->name('added.fix');
});
// "Find a room or asset" and what a QR scanner reads.
Route::middleware(['auth', 'throttle:hams'])->get('find-asset', \App\Http\Controllers\HamsFindController::class)->name('hams.assets.find');
// Print labels: by floor, or for the rooms or assets just registered.
Route::middleware(['auth', 'throttle:hams'])->prefix('asset-registry/labels')->name('hams.assets.')->controller(\App\Http\Controllers\HamsAssetLabelController::class)->group(function () {
    Route::get('/', 'index')->name('labels');
    Route::get('print', 'print')->name('labels.print');
    Route::post('printed', 'printed')->name('labels.printed');
    Route::patch('size', 'size')->name('labels.size');
});
Route::middleware(['auth', 'throttle:hams'])->get('asset-registry/request-model', [\App\Http\Controllers\HamsAssetController::class, 'requestModelForm'])
    ->name('hams.assets.request-model');
Route::middleware(['auth', 'throttle:hams', 'throttle:10,60,request-model'])->post('asset-registry/request-model', [\App\Http\Controllers\HamsAssetController::class, 'requestModel'])
    ->name('hams.assets.request-model.send');
// One asset: details, history, Edit and Move (FR-04), Retire and Reinstate (FR-05). There is no delete route.
// The id is capped at 18 digits so a huge id is a 404, not a 500 from the int type hint.
Route::middleware(['auth', 'throttle:hams'])->prefix('asset-registry/{asset}')->where(['asset' => '[0-9]{1,18}'])->name('hams.assets.')
    ->controller(\App\Http\Controllers\HamsAssetRecordController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('history', 'history')->name('history');
        Route::get('qr', 'qr')->name('qr');
        Route::get('label', 'label')->name('label');
        Route::get('condition', 'condition')->name('condition');
        Route::get('edit', 'edit')->name('edit');
        Route::patch('/', 'update')->name('update');
        Route::get('move', 'moveForm')->name('move.form');
        Route::post('move', 'move')->name('move');
        Route::get('retire', 'retireForm')->name('retire.form');
        Route::post('retire', 'retire')->name('retire');
        Route::post('reinstate', 'reinstate')->name('reinstate');
    });
// Repairs: Staff report a problem, Maintenance starts and fixes it, Staff put it back in use or return it.
Route::middleware(['auth', 'throttle:hams'])->prefix('asset-registry')->where(['asset' => '[0-9]{1,18}'])->name('hams.assets.')
    ->controller(\App\Http\Controllers\HamsRepairController::class)->group(function () {
        Route::get('problem-photos/{name}', 'photo')->where('name', '[A-Za-z0-9]{40}\.(jpg|jpeg|png|webp)')->name('problem-photo');
        Route::post('{asset}/problem', 'report')->middleware('throttle:30,60,report')->name('report');
        Route::post('{asset}/start', 'start')->name('start');
        Route::post('{asset}/fixed', 'fixed')->name('fixed');
        Route::post('{asset}/back-in-use', 'backInUse')->name('back');
        Route::post('{asset}/still-broken', 'reopen')->name('reopen');
    });
// The Files tab (TI2-185): list and download for everyone of the property, upload for the Property Admin and Staff, no delete.
Route::middleware(['auth', 'throttle:hams'])->prefix('asset-registry/{asset}/files')->where(['asset' => '[0-9]{1,18}', 'file' => '[0-9]{1,18}'])
    ->name('hams.assets.')->controller(\App\Http\Controllers\HamsAssetFilesController::class)->group(function () {
        Route::get('/', 'index')->name('files');
        Route::post('/', 'store')->middleware('throttle:30,60,files')->name('files.store');
        Route::get('{file}', 'download')->name('files.download');
    });
Route::middleware(['auth', 'throttle:hams'])->get('asset-registry/value', [\App\Http\Controllers\HamsReportController::class, 'value'])->name('hams.assets.value');
Route::middleware(['auth', 'throttle:hams'])->get('room-assets', [\App\Http\Controllers\HamsAssetController::class, 'rooms'])
    ->name('hams.assets.rooms');

// Room inspections of the signed-in user's property; the controller enforces role and property.
// Ids are capped at 18 digits so a huge id is a 404, not a 500 from the int type hint.
Route::middleware(['auth', 'throttle:hams'])->prefix('inspections')->name('hams.inspections.')
    ->controller(\App\Http\Controllers\HamsInspectionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('interval', 'updateInterval')->name('interval');
        Route::get('rounds', [\App\Http\Controllers\HamsRoundsController::class, 'edit'])->name('rounds');
        Route::put('rounds', [\App\Http\Controllers\HamsRoundsController::class, 'update'])->name('rounds.save');
        Route::post('rooms/{room}', 'open')->where('room', '[0-9]{1,18}')->name('open');
        Route::get('checklists/{checklist}', 'checklist')->where('checklist', '[0-9]{1,18}')->name('checklist');
        Route::post('checklists/{checklist}', 'submit')->where('checklist', '[0-9]{1,18}')->name('submit');
        Route::post('checklists/{checklist}/photo/{asset}', 'photo')->where(['checklist' => '[0-9]{1,18}', 'asset' => '[0-9]{1,18}'])->middleware('throttle:120,60,photo')->name('photo');
        Route::get('print', [\App\Http\Controllers\HamsReportController::class, 'sheets'])->name('sheets');
        Route::get('checklists/{checklist}/add', [\App\Http\Controllers\HamsFoundAssetController::class, 'create'])->where('checklist', '[0-9]{1,18}')->name('add');
        Route::post('checklists/{checklist}/add', [\App\Http\Controllers\HamsFoundAssetController::class, 'store'])->where('checklist', '[0-9]{1,18}')->name('add.store');
        Route::get('checklists/{checklist}/added/{found}', [\App\Http\Controllers\HamsFoundAssetController::class, 'added'])->where(['checklist' => '[0-9]{1,18}', 'found' => '[0-9]{1,18}'])->name('added');
        Route::post('{inspection}/correct', 'correct')->where('inspection', '[0-9]{1,18}')->name('correct');
        Route::get('rooms/{room}/history', 'history')->where('room', '[0-9]{1,18}')->name('history');
        Route::get('{inspection}', 'show')->where('inspection', '[0-9]{1,18}')->name('show');
    });

// The sample-data preview of the HAMS screens, used by tests/frontend; served only on a local install, never without sign-in elsewhere.
if (app()->environment('local')) {
    Route::view('hams/index.html', 'hams.preview');
}

// HAMS workspace, locked to the signed-in user's role (see User::hamsRole()).
Route::middleware(['auth', 'throttle:hams'])->get('workspace', function () {
    $role = auth()->user()->hamsRole();
    abort_unless($role, 403);

    $user = auth()->user();
    if ($role === 'system') {
        $properties = \Illuminate\Support\Facades\DB::table('companies')->whereNotNull('property_code');

        return view('hams.workspace', [
            'role' => $role,
            'total' => (clone $properties)->count(),
            'active' => (clone $properties)->where('property_active', true)->count(),
            'latest' => $properties->orderByDesc('updated_at')->limit(6)->get(),
        ]);
    }
    $managedIds = request()->attributes->get('hamsCompanyIds', []);
    if (request()->attributes->get('hamsManaged') && count($managedIds) === 1) {
        return app(\App\Http\Controllers\HamsDashboardController::class)->show(request(), (int) $managedIds[0]);
    }
    if (request()->attributes->get('hamsManaged')) {
        $propertyIds = $user->companies()->whereNotNull('property_code')->where('property_active', true)->pluck('companies.id');
        $assigned = $user->assets()->whereIn('assets.company_id', $propertyIds);

        return view('hams.workspace', [
            'role' => $role,
            'recentAssets' => $assigned->reorder('assets.updated_at', 'desc')->limit(6)->get(),
            'assetCount' => (clone $assigned)->count(),
            'locationCount' => null, 'maintenanceCount' => null, 'userCount' => null,
        ]);
    }
    $inventory = $user->can('index', \App\Models\Asset::class)
        ? \App\Models\Asset::query()->assetsForShow()
        : $user->assets();

    return view('hams.workspace', [
        'role' => $role,
        'assetCount' => (clone $inventory)->count(),
        'locationCount' => $user->can('view', \App\Models\Location::class) ? \App\Models\Location::count() : null,
        'maintenanceCount' => $user->can('index', \App\Models\Maintenance::class) ? \App\Models\Maintenance::count() : null,
        'userCount' => $user->can('index', \App\Models\User::class) ? \App\Models\User::count() : null,
        'recentAssets' => $inventory->with('model')->reorder('assets.updated_at', 'desc')->orderByDesc('assets.id')->limit(6)->get(),
    ]);
})->name('hams.workspace');

// HAMS Super Admin user access: invite Property Admins, revoke and restore accounts.
Route::middleware(['auth', 'throttle:hams', 'can:manage-property-access'])->prefix('workspace/access')->name('hams.access.')->group(function () {
    Route::get('/', [PropertyAccessController::class, 'index'])->name('index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('hams.user_access'), route('hams.access.index')));
    Route::post('/', [PropertyAccessController::class, 'store'])->middleware('throttle:hams-invites')->name('store');
    // What each role can do (TI2-179): the list, the review of a change, then the save with a reason.
    Route::get('roles', [RoleRightsController::class, 'index'])->name('rights.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('hams.access.index')
            ->push(trans('hams/role-rights.title'), route('hams.access.rights.index')));
    Route::get('roles/review', [RoleRightsController::class, 'review'])->name('rights.review')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('hams.access.rights.index')
            ->push(trans('hams/role-rights.review_title'), route('hams.access.rights.review')));
    Route::post('roles', [RoleRightsController::class, 'update'])->name('rights.update');
    Route::post('{user}/resend', [PropertyAccessController::class, 'resend'])->middleware('throttle:hams-invites')->name('resend');
    Route::get('{user}/revoke', [PropertyAccessController::class, 'confirmRevoke'])->name('revoke.confirm')
        ->breadcrumbs(fn (Trail $trail, $user) => $trail->parent('hams.access.index')
            ->push(trans('hams.revoke_access'), route('hams.access.revoke.confirm', $user)));
    Route::post('{user}/revoke', [PropertyAccessController::class, 'revoke'])->name('revoke');
    Route::post('{user}/restore', [PropertyAccessController::class, 'restore'])->name('restore');
    Route::post('{user}/role', [PropertyAccessController::class, 'changeRole'])->name('role');
    Route::post('{user}/department', [PropertyAccessController::class, 'changeDepartment'])->name('department');
});

// HAMS Property Admin users and permissions: invite, set permissions of, revoke and restore their own property's Staff and Maintenance.
Route::middleware(['auth', 'throttle:hams', 'can:manage-property-users'])->prefix('workspace/users')->name('hams.users.')->group(function () {
    Route::get('/', [PropertyUsersController::class, 'index'])->name('index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')
            ->push(trans('hams.users_and_permissions'), route('hams.users.index')));
    Route::post('/', [PropertyUsersController::class, 'store'])->middleware('throttle:hams-invites')->name('store');
    Route::post('{user}/permissions', [PropertyUsersController::class, 'updatePermissions'])->name('permissions');
    Route::post('{user}/resend', [PropertyUsersController::class, 'resend'])->middleware('throttle:hams-invites')->name('resend');
    Route::post('{user}/revoke', [PropertyUsersController::class, 'revoke'])->name('revoke');
    Route::post('{user}/restore', [PropertyUsersController::class, 'restore'])->name('restore');
    Route::post('{user}/role', [PropertyUsersController::class, 'changeRole'])->name('role');
    Route::post('{user}/department', [PropertyUsersController::class, 'changeDepartment'])->name('department');
});

// Who did what (FR-10): read only, so there is deliberately no POST, PUT or DELETE route.
Route::middleware(['auth', 'throttle:hams'])->get('workspace/history', [\App\Http\Controllers\HamsHistoryController::class, 'index'])
    ->name('hams.history.index')
    ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')->push(trans('hams.history.title'), route('hams.history.index')));

Route::middleware(['auth'])->get(
    '/',
    [DashboardController::class, 'index']
)->name('home')
    ->breadcrumbs(fn (Trail $trail) => $trail->push('Home', route('home'))
    );
