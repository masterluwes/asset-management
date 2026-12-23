<?php

namespace Tests\Feature\Users\Ui;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsInviteNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PropertyAccessTest extends TestCase
{
    private const NEW_PASSWORD = 'Harbor-House-Keys-2026';

    private function member(string $group, ?Company $company = null, array $attributes = []): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create($attributes + ['last_login' => now()]);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    private function superAdmin(): User
    {
        return $this->member('Super Admin');
    }

    private function invite(User $superAdmin, Company $company, string $email = 'ana@harborhouse.test'): string
    {
        Notification::fake();

        $this->actingAs($superAdmin)->post(route('hams.access.store'), [
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'email' => $email,
            'company_id' => $company->id,
        ])->assertRedirect(route('hams.access.index'));

        return $this->sentInviteToken($email);
    }

    private function sentInviteToken(string $email): string
    {
        $token = null;
        Notification::assertSentTo(User::where('email', $email)->first(), HamsInviteNotification::class, function (HamsInviteNotification $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        return $token;
    }

    private function setPassword(string $email, string $token): void
    {
        auth()->logout();
        $this->post(url('/password/reset'), [
            'token' => $token,
            'username' => $email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ]);
        auth()->logout();
    }

    private function passwordWorks(string $email): bool
    {
        return Hash::check(self::NEW_PASSWORD, User::where('email', $email)->first()->password);
    }

    public function test_super_admin_still_reaches_user_access_once_hams_properties_exist()
    {
        $property = Company::factory()->create(['property_code' => 'HHB-01']);
        $superAdmin = $this->superAdmin();

        Notification::fake();
        $this->actingAs($superAdmin)->get(route('hams.access.index'))->assertOk();
        $this->post(route('hams.access.store'), ['first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'company_id' => $property->id])
            ->assertRedirect(route('hams.access.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'ana@harborhouse.test']);
    }

    public function test_page_renders()
    {
        $company = Company::factory()->create(['name' => 'Harbor House']);
        $this->member('Property Admin', $company, ['first_name' => 'Ana', 'email' => 'ana@harborhouse.test']);
        Asset::factory()->create(['company_id' => $company->id, 'name' => 'Lobby TV secret asset']);

        $this->actingAs($this->superAdmin())
            ->get(route('hams.access.index'))
            ->assertOk()
            ->assertSee('ana@harborhouse.test')
            ->assertSee('Harbor House')
            ->assertDontSee('Lobby TV secret asset');
    }

    public function test_requires_permission()
    {
        $propertyAdmin = $this->member('Property Admin', Company::factory()->create());

        $this->actingAs($propertyAdmin)->get(route('hams.access.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('hams.access.index'))->assertForbidden();
        $this->actingAs($propertyAdmin)->post(route('hams.access.revoke', User::factory()->create()), ['reason' => 'x'])->assertForbidden();
    }

    public function test_accounts_can_be_filtered_by_property_role_and_status()
    {
        $harbor = Company::factory()->create();
        $bay = Company::factory()->create();
        $this->member('Property Admin', $harbor, ['email' => 'harbor-admin@hams.test']);
        $this->member('Staff', $harbor, ['email' => 'harbor-staff@hams.test']);
        $this->member('Property Admin', $bay, ['email' => 'bay-admin@hams.test', 'activated' => 0]);
        $this->member('Property Admin', $bay, ['email' => 'bay-invited@hams.test', 'last_login' => null]);
        $this->actingAs($this->superAdmin());

        $this->get(route('hams.access.index', ['company_id' => $harbor->id, 'role' => 'property']))
            ->assertSee('harbor-admin@hams.test')
            ->assertDontSee('harbor-staff@hams.test')
            ->assertDontSee('bay-admin@hams.test');

        $this->get(route('hams.access.index', ['status' => 'revoked']))
            ->assertSee('bay-admin@hams.test')
            ->assertDontSee('bay-invited@hams.test')
            ->assertDontSee('harbor-admin@hams.test');

        $this->get(route('hams.access.index', ['status' => 'invited']))
            ->assertSee('bay-invited@hams.test')
            ->assertDontSee('bay-admin@hams.test');
    }

    public function test_property_without_an_active_property_admin_is_flagged()
    {
        $this->member('Property Admin', Company::factory()->create(['name' => 'Harbor House']), ['activated' => 0]);

        $this->actingAs($this->superAdmin())
            ->get(route('hams.access.index'))
            ->assertSee(trans('hams.no_active_admin'));
    }

    public function test_invite_creates_a_property_admin_and_emails_a_set_password_link()
    {
        $superAdmin = $this->superAdmin();
        $company = Company::factory()->create();

        $this->invite($superAdmin, $company);

        $invited = User::where('email', 'ana@harborhouse.test')->first();
        $this->assertSame('ana@harborhouse.test', $invited->username);
        $this->assertSame([$company->id], $invited->companies->pluck('id')->all());
        $this->assertSame('property', $invited->hamsRole());
        $this->assertSame('invited', $invited->hamsStatus());
        $this->assertDatabaseHas('action_logs', [
            'item_type' => User::class,
            'item_id' => $invited->id,
            'action_type' => ActionType::Invited->value,
            'created_by' => $superAdmin->id,
        ]);
    }

    public function test_invite_cannot_grant_a_higher_role_or_set_a_password()
    {
        $superAdmin = $this->superAdmin();
        $superGroup = Group::factory()->create(['permissions' => '{"superuser":"1"}']);
        Notification::fake();

        $this->actingAs($superAdmin)->post(route('hams.access.store'), [
            'first_name' => 'Eve',
            'email' => 'eve@hams.test',
            'company_id' => Company::factory()->create()->id,
            'permissions' => ['superuser' => '1'],
            'groups' => [$superGroup->id],
            'password' => self::NEW_PASSWORD,
        ]);

        $invited = User::where('email', 'eve@hams.test')->first();
        $this->assertFalse($invited->isSuperUser());
        $this->assertSame(['Property Admin'], $invited->groups->pluck('name')->all());
        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $invited->password));
    }

    public function test_an_email_can_only_belong_to_one_account()
    {
        User::factory()->forCompany(Company::factory()->create())->create(['email' => 'taken@hams.test']);

        $this->actingAs($this->superAdmin())
            ->post(route('hams.access.store'), [
                'first_name' => 'Ana',
                'email' => 'taken@hams.test',
                'company_id' => Company::factory()->create()->id,
            ])
            ->assertSessionHasErrors(['people.0.email' => trans('hams.email_taken')]);

        $this->assertSame(1, User::where('email', 'taken@hams.test')->count());
    }

    public function test_invite_link_works_once_within_48_hours()
    {
        $token = $this->invite($this->superAdmin(), Company::factory()->create());

        $this->travel(47)->hours();
        $this->setPassword('ana@harborhouse.test', $token);
        $this->assertTrue($this->passwordWorks('ana@harborhouse.test'));

        User::where('email', 'ana@harborhouse.test')->first()->forceFill(['password' => bcrypt('something-else')])->save();
        $this->setPassword('ana@harborhouse.test', $token);
        $this->assertFalse($this->passwordWorks('ana@harborhouse.test'));
    }

    public function test_invite_link_expires_after_48_hours()
    {
        $token = $this->invite($this->superAdmin(), Company::factory()->create());

        $this->travel(49)->hours();
        $this->setPassword('ana@harborhouse.test', $token);

        $this->assertFalse($this->passwordWorks('ana@harborhouse.test'));
    }

    public function test_resending_an_invite_cancels_the_old_link()
    {
        $superAdmin = $this->superAdmin();
        $oldToken = $this->invite($superAdmin, Company::factory()->create());
        $invited = User::where('email', 'ana@harborhouse.test')->first();

        Notification::fake();
        $this->actingAs($superAdmin)->post(route('hams.access.resend', $invited))->assertRedirect(route('hams.access.index'));
        $newToken = $this->sentInviteToken('ana@harborhouse.test');

        $this->setPassword('ana@harborhouse.test', $oldToken);
        $this->assertFalse($this->passwordWorks('ana@harborhouse.test'));

        $this->setPassword('ana@harborhouse.test', $newToken);
        $this->assertTrue($this->passwordWorks('ana@harborhouse.test'));
    }

    public function test_revoking_blocks_sign_in_sessions_tokens_and_unused_links()
    {
        $superAdmin = $this->superAdmin();
        $staff = $this->member('Staff', Company::factory()->create(), ['password' => bcrypt(self::NEW_PASSWORD)]);
        DB::table('password_resets')->insert(['email' => $staff->email, 'token' => 'x', 'created_at' => now()]);
        DB::table('password_invites')->insert(['email' => $staff->email, 'token' => 'y', 'created_at' => now()]);

        $this->actingAs($superAdmin)
            ->post(route('hams.access.revoke', $staff), ['reason' => 'Left the hotel'])
            ->assertRedirect(route('hams.access.index'));

        $staff->refresh();
        $this->assertSame('revoked', $staff->hamsStatus());
        $this->assertDatabaseMissing('password_resets', ['email' => $staff->email]);
        $this->assertDatabaseMissing('password_invites', ['email' => $staff->email]);
        $this->assertDatabaseHas('action_logs', [
            'item_id' => $staff->id,
            'action_type' => ActionType::AccessRevoked->value,
            'note' => 'Left the hotel',
            'created_by' => $superAdmin->id,
        ]);

        $this->actingAs($staff)->get(route('hams.workspace'))->assertRedirect();
        $this->assertGuest();

        $this->actingAsForApi($staff)->getJson('/api/v1/users/me')->assertUnauthorized();

        $this->post(url('/login'), ['username' => $staff->username, 'password' => self::NEW_PASSWORD]);
        $this->assertGuest('web');
    }

    public function test_restoring_does_not_bring_back_a_remembered_sign_in_or_old_api_tokens()
    {
        $superAdmin = $this->superAdmin();
        $staff = $this->member('Staff', Company::factory()->create(), ['remember_token' => 'remembered']);
        $clientId = (string) Str::uuid();
        DB::table('oauth_clients')->insert(['id' => $clientId, 'name' => 'App', 'redirect' => '', 'personal_access_client' => 1, 'password_client' => 0, 'revoked' => 0]);
        DB::table('oauth_access_tokens')->insert([
            'id' => 'old-token', 'user_id' => $staff->id, 'client_id' => $clientId,
            'revoked' => 0, 'created_at' => now(), 'expires_at' => now()->addYear(),
        ]);
        $this->actingAs($superAdmin);

        $this->post(route('hams.access.revoke', $staff), ['reason' => 'Left the hotel']);
        $this->post(route('hams.access.restore', $staff), ['reason' => 'Rehired']);

        $this->assertTrue($staff->fresh()->isActivated());
        $this->assertNull($staff->fresh()->remember_token);
        $this->assertDatabaseHas('oauth_access_tokens', ['id' => 'old-token', 'revoked' => 1]);
    }

    public function test_revoking_needs_a_reason()
    {
        $staff = $this->member('Staff', Company::factory()->create());

        $this->actingAs($this->superAdmin())
            ->post(route('hams.access.revoke', $staff), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertTrue($staff->fresh()->isActivated());
    }

    public function test_super_admin_cannot_revoke_their_own_account()
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->post(route('hams.access.revoke', $superAdmin), ['reason' => 'Oops'])
            ->assertSessionHas('error', trans('hams.cannot_revoke_self'));

        $this->assertTrue($superAdmin->fresh()->isActivated());
    }

    public function test_revoke_page_lists_the_property_users_unselected_and_warns_about_the_last_admin()
    {
        $company = Company::factory()->create(['name' => 'Harbor House']);
        $admin = $this->member('Property Admin', $company);
        $staff = $this->member('Staff', $company, ['first_name' => 'Mia']);

        $this->actingAs($this->superAdmin())
            ->get(route('hams.access.revoke.confirm', $admin))
            ->assertOk()
            ->assertSee('value="'.$staff->id.'"', false)
            ->assertDontSee('checked', false)
            ->assertSee(trans('hams.last_admin_warning', ['property' => 'Harbor House']))
            ->assertSee(trans('hams.whole_hotel'));
    }

    public function test_revoking_a_property_admin_also_revokes_only_the_chosen_users_of_that_property()
    {
        $company = Company::factory()->create();
        $admin = $this->member('Property Admin', $company);
        $chosen = $this->member('Staff', $company);
        $notChosen = $this->member('Maintenance Personnel', $company);
        $otherProperty = $this->member('Staff', Company::factory()->create());

        $this->actingAs($this->superAdmin())
            ->post(route('hams.access.revoke', $admin), ['reason' => 'Contract ended', 'also_revoke' => [$chosen->id, $otherProperty->id]]);

        $this->assertFalse($admin->fresh()->isActivated());
        $this->assertFalse($chosen->fresh()->isActivated());
        $this->assertTrue($notChosen->fresh()->isActivated());
        $this->assertTrue($otherProperty->fresh()->isActivated());
    }

    public function test_super_admin_manages_every_property_with_property_isolation_on()
    {
        $this->settings->enableMultipleFullCompanySupport()->set(['null_company_is_floater' => 0]);
        $company = Company::factory()->create(['name' => 'Harbor House']);
        $admin = $this->member('Property Admin', $company, ['email' => 'pa@harborhouse.test']);
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->get(route('hams.access.index'))
            ->assertOk()
            ->assertSee('pa@harborhouse.test')
            ->assertSee('Harbor House');

        $this->actingAs($superAdmin)->get(route('hams.access.revoke.confirm', $admin))->assertOk();
    }

    public function test_property_admin_still_sees_only_their_property_with_property_isolation_on()
    {
        $this->settings->enableMultipleFullCompanySupport()->set(['null_company_is_floater' => 0]);
        $harbor = Company::factory()->create();
        $other = Company::factory()->create();
        $propertyAdmin = $this->member('Property Admin', $harbor);
        $outsider = $this->member('Staff', $other);

        $this->actingAs($propertyAdmin);

        $this->assertNull(User::find($outsider->id));
    }

    public function test_revoked_account_can_be_restored_with_a_reason_and_keeps_its_history()
    {
        $superAdmin = $this->superAdmin();
        $staff = $this->member('Staff', Company::factory()->create(), ['activated' => 0]);
        $history = Actionlog::factory()->count(1)->create(['item_type' => User::class, 'item_id' => $staff->id]);

        $this->actingAs($superAdmin)
            ->post(route('hams.access.restore', $staff), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertFalse($staff->fresh()->isActivated());

        $this->post(route('hams.access.restore', $staff), ['reason' => 'Rehired']);

        $this->assertTrue($staff->fresh()->isActivated());
        $this->assertDatabaseHas('action_logs', ['id' => $history->first()->id]);
        $this->assertDatabaseHas('action_logs', [
            'item_id' => $staff->id,
            'action_type' => ActionType::AccessRestored->value,
            'note' => 'Rehired',
            'created_by' => $superAdmin->id,
        ]);
    }

    public function test_unknown_account_is_a_plain_not_found()
    {
        $this->actingAs($this->superAdmin())->get(route('hams.access.revoke.confirm', 999999))->assertNotFound();
    }

    public function test_impersonation_is_turned_off()
    {
        $this->actingAs($this->superAdmin())
            ->post(route('users.impersonate.start', User::factory()->create()))
            ->assertNotFound();
    }

    public function test_impersonation_is_turned_off_even_for_the_break_glass_account()
    {
        $target = $this->member('Staff', Company::factory()->create());

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('users.impersonate.start', $target), ['note' => 'Checking their screen'])
            ->assertNotFound();

        $this->assertNull(session('impersonator_id'));
    }

    public static function lowerRoles(): array
    {
        return [
            'property admin' => ['Property Admin'],
            'staff' => ['Staff'],
            'maintenance personnel' => ['Maintenance Personnel'],
        ];
    }

    #[DataProvider('lowerRoles')]
    public function test_lower_roles_cannot_use_any_user_access_action(string $group)
    {
        $company = Company::factory()->create();
        $actor = $this->member($group, $company);
        $colleague = $this->member('Staff', $company);
        $revoked = $this->member('Staff', $company, ['activated' => 0]);
        Notification::fake();
        $this->actingAs($actor);

        $this->post(route('hams.access.store'), ['first_name' => 'Eve', 'email' => 'eve@hams.test', 'company_id' => $company->id])->assertForbidden();
        $this->post(route('hams.access.role', $actor), ['role' => 'property', 'reason' => 'Promote myself'])->assertForbidden();
        $this->post(route('hams.access.role', $colleague), ['role' => 'property', 'reason' => 'Promote'])->assertForbidden();
        $this->post(route('hams.access.revoke', $colleague), ['reason' => 'x'])->assertForbidden();
        $this->post(route('hams.access.restore', $revoked), ['reason' => 'x'])->assertForbidden();
        $this->post(route('hams.access.resend', $colleague))->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'eve@hams.test']);
        $this->assertSame($actor->hamsRole(), $actor->fresh()->hamsRole());
        $this->assertSame('staff', $colleague->fresh()->hamsRole());
        $this->assertTrue($colleague->fresh()->isActivated());
        $this->assertFalse($revoked->fresh()->isActivated());
        Notification::assertNothingSent();
    }

    public function test_super_admin_cannot_raise_a_groups_permissions_or_create_users_in_snipe_it()
    {
        $superAdmin = $this->superAdmin();
        $group = Group::where('name', 'Super Admin')->first();

        $this->actingAs($superAdmin)
            ->put(route('groups.update', $group), ['name' => 'Super Admin', 'permission' => ['superuser' => '1']])
            ->assertForbidden();
        $this->actingAs($superAdmin)
            ->post(route('users.store'), ['first_name' => 'Eve', 'username' => 'eve', 'permission' => ['superuser' => '1']])
            ->assertForbidden();
        $this->actingAsForApi($superAdmin)
            ->patchJson(route('api.groups.update', $group), ['permissions' => ['superuser' => '1']])
            ->assertForbidden();

        $this->assertSame('{}', $group->fresh()->permissions);
        $this->assertFalse($superAdmin->fresh()->isSuperUser());
        $this->assertDatabaseMissing('users', ['username' => 'eve']);
    }

    public function test_super_admin_cannot_invite_another_super_admin()
    {
        Notification::fake();

        $this->actingAs($this->superAdmin())
            ->post(route('hams.access.store'), ['first_name' => 'Eve', 'email' => 'eve@hams.test', 'role' => 'system'])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'eve@hams.test']);
    }

    public function test_break_glass_account_can_invite_a_super_admin_without_a_property()
    {
        Notification::fake();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hams.access.store'), ['first_name' => 'Sam', 'email' => 'sam@hams.test', 'role' => 'system'])
            ->assertRedirect(route('hams.access.index'));

        $invited = User::where('email', 'sam@hams.test')->first();
        $this->assertSame('system', $invited->hamsRole());
        $this->assertFalse($invited->isSuperUser());
        $this->assertCount(0, $invited->companies);
        Notification::assertSentTo($invited, HamsInviteNotification::class);
    }

    public function test_break_glass_account_cannot_be_revoked()
    {
        $breakGlass = User::factory()->superuser()->create();

        $this->actingAs($this->superAdmin())
            ->post(route('hams.access.revoke', $breakGlass), ['reason' => 'Tidy up'])
            ->assertSessionHas('error', trans('hams.cannot_revoke_break_glass'));

        $this->assertTrue($breakGlass->fresh()->isActivated());
    }

    public function test_last_active_super_admin_cannot_be_revoked()
    {
        $onlySuperAdmin = $this->superAdmin();
        $breakGlass = User::factory()->superuser()->create();

        $this->actingAs($breakGlass)
            ->post(route('hams.access.revoke', $onlySuperAdmin), ['reason' => 'Left'])
            ->assertSessionHas('error', trans('hams.last_super_admin'));
        $this->assertTrue($onlySuperAdmin->fresh()->isActivated());

        $this->superAdmin();
        $this->post(route('hams.access.revoke', $onlySuperAdmin), ['reason' => 'Left']);
        $this->assertFalse($onlySuperAdmin->fresh()->isActivated());
    }

    public function test_super_admin_lists_accounts_from_every_property()
    {
        $this->member('Property Admin', Company::factory()->create(['name' => 'Harbor House']), ['email' => 'harbor@hams.test']);
        $this->member('Staff', Company::factory()->create(['name' => 'Bay View Hotel']), ['email' => 'bay@hams.test']);

        $this->actingAs($this->superAdmin())
            ->get(route('hams.access.index'))
            ->assertSeeInOrder(['bay@hams.test', 'Bay View Hotel'])
            ->assertSeeInOrder(['harbor@hams.test', 'Harbor House']);
    }

    public function test_super_admin_can_make_an_existing_account_property_admin_with_a_reason()
    {
        $superAdmin = $this->superAdmin();
        $staff = $this->member('Staff', Company::factory()->create());

        $this->actingAs($superAdmin)
            ->post(route('hams.access.role', $staff), ['role' => 'property', 'reason' => 'New front office manager'])
            ->assertRedirect(route('hams.access.index'))
            ->assertSessionHas('success');

        $staff = $staff->fresh();
        $this->assertSame('property', $staff->hamsRole());
        $this->assertSame(['Property Admin'], $staff->groups->pluck('name')->all());

        $log = Actionlog::where('item_id', $staff->id)->where('action_type', ActionType::RoleChanged->value)->first();
        $this->assertSame($superAdmin->id, (int) $log->created_by);
        $this->assertSame('New front office manager', $log->note);
        $this->assertSame(['role' => ['old' => 'Staff', 'new' => 'Property Admin']], json_decode($log->log_meta, true));
    }

    public function test_role_change_needs_a_reason()
    {
        $staff = $this->member('Staff', Company::factory()->create());

        $this->actingAs($this->superAdmin())
            ->post(route('hams.access.role', $staff), ['role' => 'property', 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertSame('staff', $staff->fresh()->hamsRole());
    }

    public function test_role_change_cannot_be_turned_into_a_higher_role()
    {
        $staff = $this->member('Staff', Company::factory()->create());
        $superGroup = Group::factory()->create(['permissions' => '{"superuser":"1"}']);

        $extras = [
            'groups' => [$superGroup->id, Group::firstOrCreate(['name' => 'Super Admin'], ['permissions' => '{}'])->id],
            'permissions' => ['superuser' => '1'],
        ];
        $this->actingAs($this->superAdmin());

        $this->post(route('hams.access.role', $staff), ['reason' => 'Promotion', 'role' => 'system'] + $extras)->assertSessionHasErrors('role');
        $this->assertSame('staff', $staff->fresh()->hamsRole());

        $this->post(route('hams.access.role', $staff), ['reason' => 'Promotion', 'role' => 'property'] + $extras);
        $staff = $staff->fresh();
        $this->assertSame('property', $staff->hamsRole());
        $this->assertFalse($staff->isSuperUser());
    }

    public function test_super_admin_cannot_change_their_own_role_a_super_admin_or_an_account_without_a_property()
    {
        $superAdmin = $this->superAdmin();
        $otherSuperAdmin = $this->superAdmin();
        $breakGlass = User::factory()->superuser()->create();
        $noProperty = $this->member('Staff');
        $this->actingAs($superAdmin);

        $this->post(route('hams.access.role', $superAdmin), ['role' => 'property', 'reason' => 'x'])->assertSessionHas('error', trans('hams.cannot_change_own_role'));
        $this->post(route('hams.access.role', $otherSuperAdmin), ['role' => 'property', 'reason' => 'x'])->assertSessionHas('error', trans('hams.cannot_change_super_admin'));
        $this->post(route('hams.access.role', $breakGlass), ['role' => 'property', 'reason' => 'x'])->assertSessionHas('error', trans('hams.cannot_change_super_admin'));
        $this->post(route('hams.access.role', $noProperty), ['role' => 'property', 'reason' => 'x'])->assertSessionHas('error', trans('hams.needs_property'));

        $this->assertSame('system', $otherSuperAdmin->fresh()->hamsRole());
        $this->assertSame('staff', $noProperty->fresh()->hamsRole());
        $this->assertDatabaseMissing('action_logs', ['action_type' => ActionType::RoleChanged->value]);
    }

    public function test_super_admin_cannot_change_roles_through_snipe_it_user_pages_or_the_api()
    {
        $superAdmin = $this->superAdmin();
        $staff = $this->member('Staff', Company::factory()->create());
        $superGroupId = Group::firstOrCreate(['name' => 'Super Admin'], ['permissions' => '{}'])->id;

        $this->actingAs($superAdmin)
            ->put(route('users.update', $staff), ['first_name' => $staff->first_name, 'username' => $staff->username, 'groups' => [$superGroupId]])
            ->assertForbidden();
        $this->actingAsForApi($superAdmin)
            ->patchJson(route('api.users.update', $staff), ['groups' => [$superGroupId]])
            ->assertForbidden();

        $this->assertSame('staff', $staff->fresh()->hamsRole());
    }
}
