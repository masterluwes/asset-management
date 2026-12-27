<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HamsPropertyTest extends TestCase
{
    private function asAccount(User $user): self
    {
        // Each actor has a separate browser session and authentication hash.
        $this->flushSession();

        return $this->actingAs($user);
    }

    private function hotel(): int
    {
        $this->asAccount($this->superAdmin());
        $this->post('/properties', ['name' => ' Manila Hotel ', 'code' => ' mnl-01 '])->assertRedirect();
        $this->assertDatabaseHas('companies', ['name' => 'Manila Hotel', 'property_code' => 'MNL-01',
            'property_active' => 1, 'parent_id' => null]);

        return DB::table('companies')->where('property_code', 'MNL-01')->value('id');
    }

    /** A real Super Admin: the "Super Admin" group, no property, not a Snipe-IT superuser. */
    private function superAdmin(): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => 'Super Admin'], ['permissions' => '{}']));

        return $user;
    }

    private function member(int $hotel, string $role = 'Staff'): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}', 'password' => Hash::make('local-test-only')]);
        $user->groups()->attach(Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($hotel);

        return $user;
    }

    public function test_directory_and_validation()
    {
        $id = $this->hotel();
        $this->get('/properties')->assertOk()->assertSee('Manila Hotel')->assertSee('MNL-01')
            ->assertSee('href="'.route('hams.properties.create').'"', false)->assertDontSee('name="code"', false);
        $this->get('/properties/'.$id)->assertOk()->assertSee('Invite the first Property Admin')
            ->assertSee('<option value="'.route('hams.properties.show', $id).'#create" selected>', false);
        $this->post('/properties', ['name' => ' ', 'code' => ' '])->assertSessionHasErrors(['name', 'code']);
        foreach (['a', '12345678901', 'bad code', 'A_B', 'mnl-01'] as $code) {
            $this->post('/properties', ['name' => 'Other', 'code' => $code])->assertSessionHasErrors('code');
        }
        $this->assertDatabaseCount('hams_property_history', 1);
        $this->patch('/properties/0', ['name' => 'Invalid', 'code' => 'NO'])->assertNotFound();
        $this->delete('/properties/'.$id)->assertStatus(405);
        $this->patch('/properties/'.$id, ['name' => 'New', 'code' => 'abc'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('companies', ['id' => $id, 'property_code' => 'ABC']);
        $this->member($id);
        $this->patch('/properties/'.$id, ['name' => 'New', 'code' => 'xyz'])->assertSessionHasErrors('code');
        $this->patch('/properties/'.$id, ['name' => 'Renamed', 'code' => 'ABC'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('companies', ['id' => $id, 'name' => 'Renamed']);
    }

    public function test_page_renders()
    {
        $this->asAccount($this->superAdmin())->get('/properties/create')->assertOk()
            ->assertSee('Property provisioning')->assertSee('name="code"', false)->assertSee('Create property');
        $this->from('/properties/create')->post('/properties', ['name' => 'Typed Hotel', 'code' => '!'])->assertRedirect('/properties/create');
        $this->get('/properties/create')->assertSee('value="Typed Hotel"', false)->assertSee('Use 2 to 10 letters, numbers or hyphens.');
    }

    public function test_property_page_names_people_and_shows_invited_until_they_sign_in()
    {
        $id = $this->hotel();
        $user = $this->member($id, 'Property Admin');
        $user->forceFill(['first_name' => 'Mara', 'last_name' => 'Cruz', 'email' => 'mara@hotel.test', 'username' => 'mara01', 'last_login' => null])->save();
        $entry = fn (string $action, ?array $old, array $new) => DB::table('hams_property_history')->insert(['company_id' => $id, 'actor_id' => auth()->id(),
            'actor_name' => 'admin', 'role' => 'Super Admin', 'action' => $action, 'old_value' => $old ? json_encode($old) : null, 'new_value' => json_encode($new), 'created_at' => now()]);
        $entry('Property Admin invited', null, ['user_id' => $user->id]);

        $page = $this->get('/properties/'.$id)->assertOk()->assertDontSee('User #')
            ->assertSeeInOrder(['Property users (1)', 'Mara Cruz', 'mara@hotel.test', 'Invited', 'Property history', 'Mara Cruz (mara@hotel.test)', 'Invited']);
        $this->assertSame(0, preg_match('/Property Admin &middot; Active/', $page->getContent()));

        $user->forceFill(['last_login' => now()])->save();
        $entry('Access revoked', ['user_id' => $user->id, 'active' => true], ['user_id' => $user->id, 'active' => false]);
        $this->get('/properties/'.$id)->assertSeeInOrder(['Mara Cruz', 'Property Admin &middot; Active', 'Property history',
            'Mara Cruz (mara@hotel.test) &middot; Active', 'Mara Cruz (mara@hotel.test) &middot; Revoked', 'Mara Cruz (mara@hotel.test) &middot; Invited'], false);

        // A person whose record is gone is still not a number.
        $entry('Property Admin invited', null, ['user_id' => 999999]);
        $this->get('/properties/'.$id)->assertSee(trans('hams.history.unknown_person'))->assertDontSee('User #');
    }

    public function test_requires_permission()
    {
        $id = $this->hotel();
        foreach (['Property Admin', 'Staff', 'Maintenance Personnel'] as $role) {
            $this->asAccount($this->member($id, $role))->get('/properties/create')->assertForbidden();
        }
    }

    public function test_asset_permanently_locks_code()
    {
        $id = $this->hotel();
        $asset = Asset::factory()->create(['company_id' => $id]);
        // HAMS assets cannot be deleted any more (FR-05); a row deleted before that rule must still keep the code locked.
        DB::table('assets')->where('id', $asset->id)->update(['deleted_at' => now()]);
        $this->patch('/properties/'.$id, ['name' => 'Manila', 'code' => 'NEW'])->assertSessionHasErrors('code');
    }

    public function test_deactivation_and_reactivation()
    {
        $id = $this->hotel();
        $admin = auth()->user();
        $member = $this->member($id);
        $data = ['name' => 'Manila Hotel', 'code' => 'MNL-01', 'status' => 'inactive'];
        $this->patch('/properties/'.$id, $data)->assertSessionHasErrors(['reason', 'confirmation']);
        $this->patch('/properties/'.$id, $data + ['reason' => 'Closed', 'confirmation' => 'WRONG'])->assertSessionHasErrors('confirmation');
        $this->patch('/properties/'.$id, $data + ['reason' => 'Closed', 'confirmation' => 'MNL-01'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('hams_property_history', ['actor_id' => $admin->id, 'action' => 'Switched off', 'reason' => 'Closed']);
        $this->asAccount($member)->get('/workspace')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['username' => $member->username, 'password' => 'local-test-only']);
        $this->assertGuest();
        $this->assertTrue($member->fresh()->isActivated());
        $this->asAccount($admin)->patch('/properties/'.$id, ['name' => 'Manila Hotel', 'code' => 'MNL-01', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->asAccount($member)->get('/workspace')->assertOk();
    }

    public function test_inactive_property_blocks_api()
    {
        $id = $this->hotel();
        $member = $this->member($id);
        DB::table('companies')->where('id', $id)->update(['property_active' => false]);
        $this->actingAsForApi($member);
        $this->getJson('/api/v1/users/me')->assertUnauthorized()
            ->assertJson(['status' => 'error', 'messages' => trans('general.unauthorized')]);
        DB::table('companies')->where('id', $id)->update(['property_active' => true]);
        $this->getJson('/api/v1/users/me')->assertOk();
    }

    public function test_super_admin_lands_on_the_workspace_and_opens_properties()
    {
        $this->superAdmin()->forceFill(['username' => 'boss@hams.test', 'password' => Hash::make('local-test-only')])->saveQuietly();
        $this->post('/login', ['username' => 'boss@hams.test', 'password' => 'local-test-only'])->assertRedirect('/workspace');
        $this->get('/properties')->assertOk();

        // The break-glass Snipe-IT superuser can still manage properties.
        $this->asAccount(User::factory()->superuser()->create())->get('/properties')->assertOk();
    }

    public function test_only_super_admin_can_manage_properties_and_revoke_members()
    {
        $this->settings->enableMultipleFullCompanySupport();
        $id = $this->hotel();
        $admin = auth()->user();
        $manager = $this->member($id, 'Property Admin');
        $staff = $this->member($id);
        $staff->created_by = $manager->id;
        $staff->saveQuietly();
        foreach ([$manager, $staff, $this->member($id, 'Maintenance Personnel')] as $user) {
            $this->asAccount($user)->get('/properties')->assertForbidden();
            $this->post('/properties', [])->assertForbidden();
            $this->patch('/properties/'.$id, [])->assertForbidden();
            $this->get('/workspace')->assertOk()->assertDontSee('Property directory')->assertDontSee('Add property');
        }
        $this->asAccount($admin)->get('/hardware')->assertForbidden();
        $this->get('/properties/'.$id)->assertOk()->assertSee($manager->email)->assertSee($staff->email);
        $this->post("/properties/$id/members/$manager->id/revoke", ['reason' => 'Leaving'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($manager->fresh()->isActivated());
        $this->assertFalse($staff->fresh()->isActivated());
    }

    public function test_multi_company_revoke_preserves_unrelated_access()
    {
        $id = $this->hotel();
        $member = $this->member($id);
        $member->companies()->attach(\App\Models\Company::factory()->create()->id);
        $this->post("/properties/$id/members/$member->id/revoke", ['reason' => 'Leaving'])->assertStatus(409);
        $this->assertTrue($member->fresh()->isActivated());
    }

    public function test_picker_and_legacy_endpoints_are_isolated()
    {
        $id = $this->hotel();
        $other = DB::table('companies')->insertGetId(['name' => 'Hidden Hotel', 'property_code' => 'HIDE']);
        $this->delete('/companies/'.$id)->assertForbidden();
        $member = User::factory()->withoutCompany()->createAssets()->create();
        $member->companies()->attach($id);
        $this->actingAsForApi($member);
        $this->getJson('/api/v1/companies/selectlist')->assertOk()->assertSee('Manila Hotel')->assertDontSee('Hidden Hotel');
        $this->getJson('/api/v1/companies/'.$other)->assertForbidden();
        $this->deleteJson('/api/v1/companies/'.$id)->assertForbidden();
    }

    public function test_job_skips_inactive_properties_without_affecting_later_queries()
    {
        $id = $this->hotel();
        $other = DB::table('companies')->insertGetId(['name' => 'Hidden Hotel', 'property_code' => 'HIDE', 'property_active' => false]);
        $visible = Asset::factory()->create(['company_id' => $id]);
        $hidden = Asset::factory()->create(['company_id' => $other]);
        $input = new \Symfony\Component\Console\Input\ArrayInput([]);
        $output = new \Symfony\Component\Console\Output\NullOutput;
        $job = 'snipeit:upcoming-audits';
        event(new \Illuminate\Console\Events\CommandStarting($job, $input, $output));
        $this->assertNotNull(Asset::find($visible->id));
        $this->assertNull(Asset::find($hidden->id));
        // A job started by another job must not lift the filter when it finishes.
        event(new \Illuminate\Console\Events\CommandStarting('snipeit:expiring-alerts', $input, $output));
        event(new \Illuminate\Console\Events\CommandFinished('snipeit:expiring-alerts', $input, $output, 0));
        $this->assertNull(Asset::find($hidden->id));
        event(new \Illuminate\Console\Events\CommandFinished($job, $input, $output, 0));
        $this->assertNotNull(Asset::find($hidden->id));
    }

    public function test_history_cannot_be_deleted()
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Enforced by MySQL triggers.');
        }
        $id = $this->hotel();
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('hams_property_history')->where('company_id', $id)->delete();
    }

    public function test_invitation_and_cross_property_membership()
    {
        \Illuminate\Support\Facades\Notification::fake();
        $id = $this->hotel();
        $this->post("/properties/$id/invite", [
            'first_name' => 'Test', 'last_name' => 'Manager', 'email' => 'manager@hotel.test',
        ])->assertSessionHasNoErrors();
        $manager = User::where('username', 'manager@hotel.test')->firstOrFail();
        $this->assertSame('property', $manager->hamsRole());
        $this->assertDatabaseHas('company_user', ['user_id' => $manager->id, 'company_id' => $id]);
        $this->post('/properties', ['name' => 'Second Hotel', 'code' => 'SECOND'])->assertSessionHasNoErrors();
        $other = DB::table('companies')->where('property_code', 'SECOND')->value('id');
        $this->get('/properties/'.$other)->assertDontSee($manager->username);
        $this->post("/properties/$other/members/$manager->id/revoke", ['reason' => 'Test'])->assertNotFound();
        $this->assertTrue($manager->fresh()->isActivated());
        $this->asAccount($manager)->get('/properties/'.$other)->assertForbidden();
        $this->get('/workspace')->assertOk()->assertDontSee('Second Hotel');
    }
}
