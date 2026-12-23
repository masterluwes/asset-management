<?php

namespace Tests\Feature\Users\Ui;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsInviteNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PropertyUsersTest extends TestCase
{
    private Company $property;

    private User $propertyAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->property = Company::factory()->create(['name' => 'Harbor House']);
        $this->propertyAdmin = $this->member('Property Admin', $this->property);
    }

    private function member(string $group, ?Company $company = null, array $attributes = []): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create($attributes + ['last_login' => now(), 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    public function test_page_renders()
    {
        $staff = $this->member('Staff', $this->property, ['email' => 'mia@harborhouse.test']);
        $this->member('Maintenance Personnel', $this->property, ['email' => 'ben@harborhouse.test']);
        $this->member('Property Admin', $this->property, ['email' => 'other.admin@harborhouse.test']);
        $this->member('Staff', Company::factory()->create(), ['email' => 'elsewhere@other.test']);
        $staff->forceFill(['permissions' => '{"assets.edit":"1"}'])->saveQuietly();

        $this->actingAs($this->propertyAdmin)->get(route('hams.users.index'))
            ->assertOk()
            ->assertSee('mia@harborhouse.test')
            ->assertSee('ben@harborhouse.test')
            ->assertSee(trans('hams.permissions.manage_assets'))
            ->assertDontSee('other.admin@harborhouse.test')
            ->assertDontSee($this->propertyAdmin->email)
            ->assertDontSee('elsewhere@other.test');
    }

    public function test_requires_permission()
    {
        $this->actingAs($this->member('Staff', $this->property))->get(route('hams.users.index'))->assertForbidden();
        $this->actingAs($this->member('Maintenance Personnel', $this->property))->get(route('hams.users.index'))->assertForbidden();
        $this->actingAs($this->member('Super Admin'))->get(route('hams.users.index'))->assertForbidden();
        $this->actingAs(User::factory()->superuser()->create())->get(route('hams.users.index'))->assertForbidden();
    }

    public function test_users_page_opens_for_a_property_with_a_property_code()
    {
        $this->property->forceFill(['property_code' => 'HHB-01'])->save();
        $this->member('Staff', $this->property, ['email' => 'mia@harborhouse.test']);

        $this->actingAs($this->propertyAdmin)->get(route('hams.users.index'))->assertOk()->assertSee('mia@harborhouse.test');
        $this->actingAs($this->member('Staff', $this->property))->get(route('hams.users.index'))->assertForbidden();
    }

    public function test_property_admin_invites_staff_into_their_own_property_with_chosen_permissions()
    {
        Notification::fake();
        $otherProperty = Company::factory()->create();

        $this->actingAs($this->propertyAdmin)->post(route('hams.users.store'), [
            'first_name' => 'Mia',
            'email' => 'mia@harborhouse.test',
            'role' => 'staff',
            'permissions' => ['manage_assets', 'export_records'],
            'company_id' => $otherProperty->id,
        ])->assertRedirect(route('hams.users.index'));

        $invited = User::where('email', 'mia@harborhouse.test')->firstOrFail();
        $this->assertSame('staff', $invited->hamsRole());
        $this->assertSame([$this->property->id], $invited->companies->pluck('id')->all());
        $this->assertTrue($invited->hasAccess('assets.edit'));
        $this->assertTrue($invited->hasAccess('hams.export_records'));
        $this->assertFalse($invited->hasAccess('hams.verify_repairs'));
        $this->assertSame($invited->noPassword(), $invited->password);
        Notification::assertSentTo($invited, HamsInviteNotification::class);
        $this->assertDatabaseHas('action_logs', ['item_id' => $invited->id, 'action_type' => ActionType::Invited->value, 'created_by' => $this->propertyAdmin->id]);
    }

    public function test_property_admin_invites_maintenance_personnel_without_extra_permissions()
    {
        Notification::fake();

        $this->actingAs($this->propertyAdmin)->post(route('hams.users.store'), [
            'first_name' => 'Rob',
            'email' => 'rob@harborhouse.test',
            'role' => 'maintenance',
        ])->assertRedirect(route('hams.users.index'));

        $invited = User::where('email', 'rob@harborhouse.test')->firstOrFail();
        $this->assertSame('maintenance', $invited->hamsRole());
        $this->assertSame([$this->property->id], $invited->companies->pluck('id')->all());
        foreach (User::HAMS_PERMISSIONS as $permission) {
            $this->assertFalse($invited->hasAccess($permission));
        }
        Notification::assertSentTo($invited, HamsInviteNotification::class);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function escalatingInvites(): array
    {
        return [
            'admin role' => [['role' => 'property'], 'people.0.role'],
            'super admin role' => [['role' => 'system'], 'people.0.role'],
            'admin permission' => [['permissions' => ['admin']], 'permissions.0'],
            'user management permission' => [['permissions' => ['users.edit']], 'permissions.0'],
            'superuser permission' => [['permissions' => ['superuser' => '1']], 'permissions.superuser'],
        ];
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function malformedInvites(): array
    {
        return [
            'names as a list' => [['first_name' => ['Mia'], 'last_name' => ['Cruz']]],
            'email as a list' => [['email' => ['mia@harborhouse.test']]],
            'permissions as plain text' => [['permissions' => 'manage_assets']],
        ];
    }

    #[DataProvider('malformedInvites')]
    public function test_users_page_still_shows_after_a_malformed_invite(array $attempt)
    {
        $this->actingAs($this->propertyAdmin)->from(route('hams.users.index'))
            ->post(route('hams.users.store'), $attempt + ['first_name' => 'Mia', 'email' => 'mia@harborhouse.test', 'role' => 'staff'])
            ->assertRedirect(route('hams.users.index'))
            ->assertSessionHasErrors();

        $this->get(route('hams.users.index'))->assertOk()->assertSee(trans('hams.invite_person'));
        $this->assertDatabaseMissing('users', ['email' => 'mia@harborhouse.test']);
    }

    #[DataProvider('escalatingInvites')]
    public function test_invite_that_tries_to_give_admin_power_is_refused(array $attempt, string $errorKey)
    {
        Notification::fake();

        $this->actingAs($this->propertyAdmin)
            ->post(route('hams.users.store'), $attempt + ['first_name' => 'Eve', 'email' => 'eve@harborhouse.test', 'role' => 'staff'])
            ->assertSessionHasErrors($errorKey);

        $this->assertDatabaseMissing('users', ['email' => 'eve@harborhouse.test']);
        Notification::assertNothingSent();
    }

    public function test_permissions_turn_on_and_off_keep_other_permissions_and_are_logged()
    {
        $staff = $this->member('Staff', $this->property);
        $staff->forceFill(['permissions' => '{"assets.edit":"1","assets.view":"1"}'])->saveQuietly();

        $this->actingAs($this->propertyAdmin)
            ->post(route('hams.users.permissions', $staff), ['permissions' => ['verify_repairs']])
            ->assertRedirect(route('hams.users.index'));

        $staff = $staff->fresh();
        $this->assertFalse($staff->hasAccess('assets.edit'));
        $this->assertTrue($staff->hasAccess('hams.verify_repairs'));
        $this->assertTrue($staff->hasAccess('assets.view'));
        $this->assertDatabaseHas('action_logs', [
            'item_id' => $staff->id,
            'action_type' => ActionType::PermissionsChanged->value,
            'created_by' => $this->propertyAdmin->id,
            'log_meta' => json_encode(['permissions' => ['old' => 'Manage assets', 'new' => 'Verify repairs']]),
        ]);

        $this->post(route('hams.users.permissions', $staff), []);
        $this->assertFalse($staff->fresh()->hasAccess('hams.verify_repairs'));
    }

    public function test_permission_change_applies_on_the_next_request_without_signing_out()
    {
        $staff = $this->member('Staff', $this->property);
        $this->actingAs($staff)->get(route('hams.users.index'))->assertForbidden();
        $this->assertFalse(auth()->user()->hasAccess('hams.export_records'));

        $this->actingAs($this->propertyAdmin)->post(route('hams.users.permissions', $staff), ['permissions' => ['export_records']]);

        $this->assertTrue(User::find($staff->id)->hasAccess('hams.export_records'));
    }

    public function test_permission_change_that_tries_to_give_admin_power_is_refused()
    {
        $staff = $this->member('Staff', $this->property);

        $this->actingAs($this->propertyAdmin)
            ->post(route('hams.users.permissions', $staff), ['permissions' => ['users.edit', 'admin']])
            ->assertSessionHasErrors(['permissions.0', 'permissions.1']);
        $this->post(route('hams.users.permissions', $staff), ['permissions' => ['superuser' => '1']])
            ->assertSessionHasErrors('permissions.superuser');

        $staff = $staff->fresh();
        $this->assertFalse($staff->hasAccess('users.edit'));
        $this->assertFalse($staff->isAdmin());
        $this->assertFalse($staff->isSuperUser());
    }

    public function test_no_hams_permission_gives_admin_power()
    {
        $staff = $this->member('Staff', $this->property);
        $staff->forceFill(['permissions' => json_encode(array_fill_keys(User::HAMS_PERMISSIONS, '1'))])->saveQuietly();
        $staff = $staff->fresh();

        $this->assertTrue($staff->hasAccess('assets.edit'));
        $this->assertFalse($staff->isAdmin());
        $this->assertFalse($staff->isSuperUser());
        $this->assertFalse($staff->can('admin'));
        foreach (['import', 'reports.view', 'activity.view', 'manage-property-users', 'manage-property-access'] as $adminAbility) {
            $this->assertFalse($staff->can($adminAbility), $adminAbility);
        }
        $this->assertFalse($staff->can('create', User::class));
        $this->assertFalse($staff->can('update', $this->propertyAdmin));
        $this->assertFalse($staff->can('update', Group::first()));
    }

    public function test_property_admin_cannot_give_admin_power_through_snipe_it_pages_or_the_api()
    {
        $staff = $this->member('Staff', $this->property);
        $staffGroup = Group::where('name', 'Staff')->first();

        $this->actingAs($this->propertyAdmin)
            ->put(route('users.update', $staff), ['first_name' => $staff->first_name, 'username' => $staff->username, 'permission' => ['superuser' => '1', 'admin' => '1']])
            ->assertForbidden();
        $this->put(route('groups.update', $staffGroup), ['name' => 'Staff', 'permission' => ['admin' => '1']])->assertForbidden();
        $this->actingAsForApi($this->propertyAdmin)
            ->patchJson(route('api.users.update', $staff), ['permissions' => ['superuser' => '1']])
            ->assertForbidden();
        $this->patchJson(route('api.groups.update', $staffGroup), ['permissions' => ['admin' => '1']])->assertForbidden();

        $this->assertFalse($staff->fresh()->isSuperUser());
        $this->assertFalse($staff->fresh()->isAdmin());
        $this->assertSame('{}', $staffGroup->fresh()->permissions);
        $this->assertFalse($this->propertyAdmin->fresh()->isAdmin());
    }

    public function test_property_admin_cannot_reach_other_properties_property_admins_or_themselves()
    {
        $elsewhere = $this->member('Staff', Company::factory()->create());
        $otherAdmin = $this->member('Property Admin', $this->property);
        $superAdmin = $this->member('Super Admin');
        $this->actingAs($this->propertyAdmin);

        foreach ([$elsewhere, $otherAdmin, $this->propertyAdmin, $superAdmin] as $target) {
            $this->post(route('hams.users.permissions', $target), ['permissions' => ['manage_assets']])->assertNotFound();
            $this->post(route('hams.users.revoke', $target), ['reason' => 'x'])->assertNotFound();
            $this->post(route('hams.users.restore', $target), ['reason' => 'x'])->assertNotFound();
            $this->post(route('hams.users.resend', $target))->assertNotFound();
            $this->assertTrue($target->fresh()->isActivated());
            $this->assertFalse($target->fresh()->hasAccess('assets.edit'));
        }
    }

    public function test_actions_on_another_propertys_user_are_logged_as_blocked_and_still_not_found()
    {
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $securityLog = Log::channel('security')->getLogger()->getHandlers()[0];
        $elsewhere = $this->member('Staff', Company::factory()->create());
        $this->actingAs($this->propertyAdmin);

        // Out of reach in our own property, or in no property: not found, but not a cross-property request.
        foreach ([$this->member('Property Admin', $this->property), $this->member('Super Admin')] as $target) {
            $this->post(route('hams.users.revoke', $target), ['reason' => 'x'])->assertNotFound();
        }
        $this->assertCount(0, $securityLog->getRecords());

        $this->post(route('hams.users.permissions', $elsewhere), ['permissions' => ['manage_assets']])->assertNotFound();
        $this->post(route('hams.users.revoke', $elsewhere), ['reason' => 'x'])->assertNotFound();
        $this->post(route('hams.users.restore', $elsewhere), ['reason' => 'x'])->assertNotFound();
        $this->post(route('hams.users.resend', $elsewhere))->assertNotFound();

        $this->assertCount(4, $securityLog->getRecords());
        foreach (['permissions', 'revoke', 'restore', 'resend'] as $action) {
            $this->assertTrue($securityLog->hasWarningThatPasses(fn (LogRecord $record) => $record->message === 'Blocked cross-property request'
                && $record->context['user_id'] === $this->propertyAdmin->id && $record->context['model'] === User::class
                && $record->context['ids'] === [$elsewhere->id] && $record->context['url'] === route('hams.users.'.$action, $elsewhere)), $action.' was not logged');
        }
    }

    public function test_revoke_needs_a_reason_blocks_sign_in_and_can_be_restored_with_a_reason()
    {
        $staff = $this->member('Maintenance Personnel', $this->property);
        $this->actingAs($this->propertyAdmin);

        $this->post(route('hams.users.revoke', $staff), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertTrue($staff->fresh()->isActivated());

        $this->post(route('hams.users.revoke', $staff), ['reason' => 'Left the hotel'])->assertRedirect(route('hams.users.index'));
        $this->assertSame('revoked', $staff->fresh()->hamsStatus());
        $this->assertDatabaseHas('action_logs', ['item_id' => $staff->id, 'action_type' => ActionType::AccessRevoked->value, 'note' => 'Left the hotel', 'created_by' => $this->propertyAdmin->id]);

        $this->actingAs($staff->fresh())->get(route('hams.workspace'))->assertRedirect();
        $this->assertGuest();

        $this->actingAs($this->propertyAdmin)->post(route('hams.users.restore', $staff), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('hams.users.restore', $staff), ['reason' => 'Rehired']);
        $this->assertTrue($staff->fresh()->isActivated());
        $this->assertDatabaseHas('action_logs', ['item_id' => $staff->id, 'action_type' => ActionType::AccessRestored->value, 'note' => 'Rehired']);
    }

    public function test_invite_permission_change_revoke_and_restore_show_in_history_with_readable_labels()
    {
        Notification::fake();
        $this->actingAs($this->propertyAdmin)->post(route('hams.users.store'), ['first_name' => 'Mia', 'email' => 'mia@harborhouse.test', 'role' => 'staff']);
        $mia = User::where('email', 'mia@harborhouse.test')->firstOrFail();
        $this->post(route('hams.users.permissions', $mia), ['permissions' => ['manage_assets']]);
        $this->post(route('hams.users.revoke', $mia), ['reason' => 'Left the hotel']);
        $this->post(route('hams.users.restore', $mia), ['reason' => 'Rehired']);

        $history = Actionlog::where('item_type', User::class)->where('item_id', $mia->id)->orderBy('id')->get();
        // Snipe-IT logs "create new" itself when the account is made.
        $this->assertSame(['create new', 'invited', 'permissions changed', 'access revoked', 'access restored'], $history->map(fn ($log) => $log->present()->actionType())->all());
        $this->assertTrue($history->every(fn ($log) => $log->created_by === $this->propertyAdmin->id));
        $this->assertSame(['old' => trans('hams.no_extra_permissions'), 'new' => trans('hams.permissions.manage_assets')], (array) json_decode($history[2]->log_meta)->permissions);
    }

    public function test_invite_can_be_resent_only_while_pending()
    {
        Notification::fake();
        $invited = $this->member('Staff', $this->property, ['last_login' => null]);
        $active = $this->member('Staff', $this->property);
        $this->actingAs($this->propertyAdmin);

        $this->post(route('hams.users.resend', $invited))->assertSessionHas('success');
        $this->post(route('hams.users.resend', $active))->assertSessionHas('error', trans('hams.invite_not_pending'));

        Notification::assertSentTo($invited, HamsInviteNotification::class);
        Notification::assertNotSentTo($active, HamsInviteNotification::class);
    }
}
