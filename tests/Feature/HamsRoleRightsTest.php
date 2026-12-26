<?php

namespace Tests\Feature;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * What each role can do (TI2-179): the Super Admin sees it as checkboxes, reviews a change, saves it with a reason,
 * and every page and menu of the role follows it on the next request.
 */
class HamsRoleRightsTest extends TestCase
{
    private Company $property;

    private User $superAdmin;

    private User $propertyAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->property = Company::factory()->create(['property_code' => 'HBH']);
        $this->superAdmin = $this->member('Super Admin');
        $this->propertyAdmin = $this->member('Property Admin');
    }

    private function member(string $group, array $permissions = []): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => json_encode((object) $permissions), 'last_login' => now()]);
        $user->companies()->sync($group === 'Super Admin' ? [] : [$this->property->id]);
        $user->syncLegacyCompanyIdMirror();
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    /**
     * Saves the ticks the way the page does: through the review, with the version it gives.
     *
     * @param  array<string, list<string>>  $rights
     */
    private function saveRights(array $rights, string $reason = 'New way of working'): TestResponse
    {
        $rights = array_map(fn (array $ticked) => ['', ...$ticked], $rights);
        $review = $this->actingAs($this->superAdmin)->get(route('hams.access.rights.review', ['rights' => $rights]))->assertOk();

        return $this->post(route('hams.access.rights.update'), ['rights' => $rights, 'reason' => $reason, 'version' => $review->viewData('version')]);
    }

    /**
     * @return list<string>
     */
    private function menuLinks(User $user): array
    {
        $html = $this->actingAs($user)->get(route('hams.workspace'))->assertOk()->getContent();
        $this->assertSame(1, preg_match("/window\.hamsSession = JSON\.parse\('(.*?)'\);/s", $html, $session));

        return array_keys(json_decode(json_decode('"'.$session[1].'"'), true)['links']);
    }

    public function test_page_renders()
    {
        $this->actingAs($this->superAdmin)->get(route('hams.access.index'))->assertSee(route('hams.access.rights.index'));

        $page = $this->get(route('hams.access.rights.index'))->assertOk()
            ->assertSee(['Property Admin', 'Staff', 'Maintenance Personnel', 'Super Admin', 'Register and edit assets', 'Give access to staff']);

        // Until somebody changes them, the roles do what they always did.
        $this->assertSame(User::HAMS_ROLE_RIGHTS, $page->viewData('rights'));
    }

    public function test_requires_permission()
    {
        foreach (['Property Admin', 'Staff', 'Maintenance Personnel'] as $role) {
            $this->actingAs($this->member($role))->get(route('hams.access.rights.index'))->assertForbidden();
            $this->get(route('hams.access.rights.review', ['rights' => ['staff' => ['']]]))->assertForbidden();
            $this->post(route('hams.access.rights.update'), ['rights' => ['staff' => ['manage_assets']], 'reason' => 'x', 'version' => 'x'])->assertForbidden();
        }
    }

    public function test_a_change_is_reviewed_first_then_saved_with_its_reason_in_history()
    {
        $this->member('Staff');
        $this->actingAs($this->superAdmin)->get(route('hams.access.rights.review', ['rights' => ['staff' => ['', 'add_files', 'manage_assets']]]))
            ->assertOk()->assertSeeInOrder(['Staff', 'Affects 1 person.', 'Will be able to', 'Register and edit assets', 'Will no longer be able to', 'Inspect rooms'])
            ->assertDontSee('Maintenance Personnel');
        $this->assertTrue(User::hamsRoleRights('staff')['inspect_rooms'], 'the review saves nothing');

        $this->saveRights(['staff' => ['add_files', 'manage_assets']], 'Staff now register new TVs')
            ->assertRedirect(route('hams.access.rights.index'))->assertSessionHas('success', "Saved for Staff. The change applies on each person's next action.");

        $log = Actionlog::withoutGlobalScopes()->where('action_type', ActionType::RoleRightsChanged->value)->sole();
        $this->assertSame([$this->superAdmin->id, 'Staff now register new TVs', 'Super Admin'], [$log->created_by, $log->note, $log->hams_role]);
        $this->get(route('hams.history.index'))->assertOk()
            ->assertSee(['What a role can do changed', 'Staff now register new TVs', 'Inspect rooms, Add files to assets', 'Add files to assets, Register and edit assets']);
        $this->actingAs($this->propertyAdmin)->get(route('hams.history.index'))->assertOk()->assertDontSee('Staff now register new TVs');
    }

    public function test_the_pages_and_menu_of_staff_and_maintenance_follow_the_change()
    {
        $staff = $this->member('Staff');
        $maintenance = $this->member('Maintenance Personnel');
        $asset = Asset::factory()->create(['company_id' => $this->property->id]);
        $this->actingAs($staff)->get(route('hams.inspections.index'))->assertOk();
        $this->get(route('hams.assets.create'))->assertForbidden();
        $this->actingAs($maintenance)->get(route('hams.assets.files', $asset->id))->assertOk()->assertViewHas('canUpload', false);

        $this->saveRights(['staff' => ['manage_assets'], 'maintenance' => ['add_files']]);

        $this->assertNotContains('inspections', $this->menuLinks($staff));
        $this->get(route('hams.inspections.index'))->assertForbidden();
        $this->get(route('hams.assets.create'))->assertOk();
        $this->get(route('hams.assets.files', $asset->id))->assertViewHas('canUpload', false);
        $this->post(route('hams.assets.files.store', $asset->id), ['file' => [UploadedFile::fake()->create('manual.pdf', 10, 'application/pdf')]])->assertForbidden();
        $this->actingAs($maintenance)->get(route('hams.assets.files', $asset->id))->assertViewHas('canUpload', true);
        // A role the form did not send stays as it was.
        $this->actingAs($this->propertyAdmin)->get(route('hams.inspections.index'))->assertOk();
    }

    public function test_the_property_admin_role_loses_only_what_was_turned_off()
    {
        $asset = Asset::factory()->create(['company_id' => $this->property->id]);
        $this->assertSame(['calendar', 'profile', 'locations', 'departments', 'assets', 'inspections', 'users', 'reports', 'activity'], $this->menuLinks($this->propertyAdmin));

        $this->saveRights(['property' => ['retire_assets']]);

        $this->assertSame(['calendar', 'profile', 'locations', 'assets', 'reports', 'activity'], $this->menuLinks($this->propertyAdmin));
        $this->get(route('hams.workspace'))->assertDontSee(route('hams.assets.create'))->assertDontSee(route('hams.inspections.index'));
        $this->get(route('hams.locations.index'))->assertOk()->assertViewHas('canManage', false);
        foreach (['hams.locations.classes.index', 'hams.departments.index', 'hams.users.index', 'hams.inspections.index', 'hams.assets.create'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
        $this->post(route('hams.locations.floors.store'), ['name' => 'Floor 9'])->assertForbidden();
        $this->patch(route('hams.inspections.interval'), ['interval' => 5])->assertForbidden();
        $this->get(route('hams.assets.show', $asset->id))->assertOk()->assertSee(route('hams.assets.retire.form', $asset->id))->assertDontSee(route('hams.assets.edit', $asset->id));
        $this->get(route('hams.assets.retire.form', $asset->id))->assertOk();

        $this->saveRights(['property' => ['manage_assets']]);
        $this->actingAs($this->propertyAdmin)->get(route('hams.assets.retire.form', $asset->id))->assertForbidden();
        $this->post(route('hams.assets.retire', $asset->id))->assertForbidden();
        $this->post(route('hams.assets.reinstate', $asset->id))->assertForbidden();
    }

    public function test_extra_work_and_a_persons_own_permission_still_count()
    {
        $ben = $this->member('Maintenance Personnel');
        $ben->groups()->attach(Group::firstOrCreate(['name' => User::HAMS_EXTRA_WORK['staff']], ['permissions' => '{}'])->id);
        $mia = $this->member('Staff', ['assets.edit' => '1']);

        $this->assertTrue($ben->fresh()->hamsCan('inspect_rooms'));
        $this->actingAs($this->propertyAdmin)->get(route('hams.users.index'))
            ->assertSee(['See the assets in each room, Inspect rooms, Add files to assets', 'See floors, rooms and asset details']);
        $this->saveRights(['staff' => []]);
        $this->actingAs($this->propertyAdmin)->get(route('hams.users.index'))->assertOk()->assertSee('See the assets in each room')->assertDontSee('Inspect rooms');

        $this->actingAs($ben->fresh())->get(route('hams.inspections.index'))->assertForbidden();
        $this->actingAs($mia)->get(route('hams.assets.create'))->assertOk();
    }

    public function test_the_super_admin_role_and_rights_of_another_role_are_refused()
    {
        $this->actingAs($this->superAdmin)->from(route('hams.access.rights.index'));
        foreach ([['system' => ['']], ['staff' => ['give_access']], ['staff' => ['accounts']], ['maintenance' => ['manage_assets']], ['staff' => [['x']]], 'x'] as $rights) {
            $this->get(route('hams.access.rights.review', ['rights' => $rights]))->assertRedirect()->assertSessionHasErrors();
            $this->post(route('hams.access.rights.update'), ['rights' => $rights, 'reason' => 'x', 'version' => 'x'])->assertRedirect()->assertSessionHasErrors();
        }

        $this->assertDatabaseMissing('action_logs', ['action_type' => ActionType::RoleRightsChanged->value]);
        $this->get(route('hams.access.index'))->assertOk();
    }

    public function test_a_missing_reason_no_change_or_a_change_by_someone_else_saves_nothing()
    {
        $rights = ['staff' => ['', 'add_files']];
        $review = $this->actingAs($this->superAdmin)->get(route('hams.access.rights.review', ['rights' => $rights]));
        $version = $review->viewData('version');

        $this->from(route('hams.access.rights.review', ['rights' => $rights]))->post(route('hams.access.rights.update'), ['rights' => $rights, 'version' => $version])
            ->assertRedirect(route('hams.access.rights.review', ['rights' => $rights]))->assertSessionHasErrors('reason');
        $this->get(route('hams.access.rights.review', ['rights' => ['staff' => ['', 'inspect_rooms', 'add_files']]]))
            ->assertRedirect(route('hams.access.rights.index'))->assertSessionHas('error');
        $this->assertTrue(User::hamsRoleRights('staff')['inspect_rooms']);

        $this->saveRights(['maintenance' => ['add_files']]);
        $page = $this->followingRedirects()->post(route('hams.access.rights.update'), ['rights' => $rights + ['property' => ['']], 'reason' => 'Staff only add files now', 'version' => $version])->assertOk()
            ->assertSee([trans('hams/role-rights.changed_meanwhile'), 'Staff only add files now']);
        $this->assertTrue(User::hamsRoleRights('staff')['inspect_rooms']);
        // The ticks are kept, also of a role with every box unticked, and what the other person saved stays.
        $this->assertSame([['', 'add_files'], [''], ['', 'add_files']], [$page->viewData('chosen')['staff'], $page->viewData('chosen')['property'], $page->viewData('chosen')['maintenance']]);

        $this->post(route('hams.access.rights.update'), ['rights' => $page->viewData('chosen'), 'reason' => 'Staff only add files now', 'version' => $page->viewData('version')])->assertSessionHas('success');
        $this->assertFalse(User::hamsRoleRights('staff')['inspect_rooms']);
    }

    public function test_saving_keeps_the_other_permissions_of_the_group()
    {
        Group::where('name', 'Property Admin')->update(['permissions' => '{"self.api":1}']);

        $this->saveRights(['property' => ['give_access']]);

        $saved = json_decode(Group::where('name', 'Property Admin')->value('permissions'), true);
        $this->assertSame([1, 1, 0], [$saved['self.api'], $saved['hams.role.give_access'], $saved['hams.role.manage_rooms']]);
    }
}
