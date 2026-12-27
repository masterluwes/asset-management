<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Tests\TestCase;

/**
 * The people lists of Users and permissions and of User access (TI2-190): one Actions menu per person with only what
 * can be done for them, a search by name or email, and the invite form behind a button.
 */
class HamsPeopleListTest extends TestCase
{
    private Company $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->property = Company::factory()->create(['name' => 'Harbor House', 'property_code' => 'HBH', 'property_active' => 1]);
    }

    private function member(string $group, array $attributes = [], ?Company $company = null): User
    {
        $company ??= $group === 'Super Admin' ? null : $this->property;
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create($attributes + ['last_login' => now(), 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    /**
     * The actions in one person's menu, in order, or null when the person has no menu.
     *
     * @return list<string>|null
     */
    private function menu(string $page, User $user): ?array
    {
        if (! preg_match('/<div popover id="actions-'.$user->id.'".*?<\/div>/s', $page, $menu)) {
            return null;
        }
        preg_match_all('/<(?:summary|a|button type="submit") class="button(?: revoke)?"[^>]*>(.*?)</s', $menu[0], $actions);

        return array_map('trim', $actions[1]);
    }

    public function test_each_person_has_one_menu_with_only_what_can_be_done_for_them_on_users()
    {
        $active = $this->member('Staff');
        $invited = $this->member('Maintenance Personnel', ['last_login' => null]);
        $revoked = $this->member('Staff', ['activated' => 0]);

        $page = $this->actingAs($this->member('Property Admin'))->get(route('hams.users.index'))->assertOk()->getContent();

        $this->assertSame(['Permissions', 'Make Maintenance Personnel', 'Revoke'], $this->menu($page, $active));
        $this->assertSame(['Permissions', 'Make Staff', 'Resend invite', 'Revoke'], $this->menu($page, $invited));
        $this->assertSame(['Restore'], $this->menu($page, $revoked));
        $this->assertSame(3, substr_count($page, 'popovertarget='));
        $this->assertStringContainsString('aria-label="'.e('Actions for '.$active->full_name).'"', $page);
    }

    public function test_each_person_has_one_menu_with_only_what_can_be_done_for_them_on_user_access()
    {
        $superAdmin = $this->member('Super Admin');
        $otherSuperAdmin = $this->member('Super Admin');
        $propertyAdmin = $this->member('Property Admin', ['last_login' => null]);
        $revoked = $this->member('Staff', ['activated' => 0]);

        $page = $this->actingAs($superAdmin)->get(route('hams.access.index'))->assertOk()->getContent();

        $this->assertSame(['Resend invite', 'Make Staff', 'Revoke'], $this->menu($page, $propertyAdmin));
        $this->assertSame(['Revoke'], $this->menu($page, $otherSuperAdmin));
        $this->assertSame(['Restore'], $this->menu($page, $revoked));
        $this->assertNull($this->menu($page, $superAdmin), 'nobody acts on their own account');
    }

    public function test_search_finds_people_by_name_or_email_and_never_someone_of_another_property()
    {
        $this->member('Staff', ['first_name' => 'Niña', 'last_name' => 'Peña', 'email' => 'nina@harborhouse.test']);
        $this->member('Staff', ['first_name' => 'Ben', 'last_name' => 'Santos', 'email' => 'ben@harborhouse.test']);
        $this->member('Staff', ['first_name' => 'Ben', 'last_name' => 'Elsewhere', 'email' => 'ben@other.test'], Company::factory()->create());
        $this->actingAs($this->member('Property Admin'));
        $found = fn (mixed $search) => $this->get(route('hams.users.index', ['q' => $search]))->assertOk()->viewData('users')->pluck('email')->all();

        $this->assertSame(['nina@harborhouse.test'], $found('nina  PENA'));
        $this->assertSame(['ben@harborhouse.test'], $found('ben@'));
        $this->assertSame(['ben@harborhouse.test', 'nina@harborhouse.test'], $found(' '));
        $this->assertCount(2, $found(['ben']), 'a search sent as a list is ignored');

        // The heading keeps counting the whole team, and the typed text stays.
        $this->get(route('hams.users.index', ['q' => 'zoe']))->assertOk()->assertSee('Harbor House staff (2)')
            ->assertSee('value="zoe"', false)->assertSee('Nobody matches "zoe"')->assertDontSee('ben@harborhouse.test');
    }

    public function test_search_on_user_access_works_together_with_the_filters()
    {
        $this->member('Property Admin', ['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@harborhouse.test']);
        $this->member('Staff', ['first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => 'cruz@harborhouse.test']);
        $this->actingAs($this->member('Super Admin', ['first_name' => 'Sam', 'last_name' => 'Lee']));

        $this->assertSame(['ana@harborhouse.test'], $this->get(route('hams.access.index', ['q' => 'ana', 'role' => 'property']))->viewData('users')->pluck('email')->values()->all());
        $page = $this->get(route('hams.access.index', ['q' => 'zoe', 'role' => 'property']))->assertOk()->assertSee('value="zoe"', false)->assertSee('Nobody matches "zoe"');
        // The search does not change how many admins a property has.
        $this->assertSame(1, $page->viewData('properties')->firstWhere('company.id', $this->property->id)['admins']);
    }

    public function test_the_invite_form_is_closed_until_an_invite_is_refused_and_then_keeps_what_was_typed()
    {
        $taken = $this->member('Staff')->email;
        foreach ([['Property Admin', 'hams.users', ['role' => 'staff']], ['Super Admin', 'hams.access', ['company_id' => $this->property->id]]] as [$group, $route, $extra]) {
            $this->actingAs($this->member($group))->get(route($route.'.index'))->assertOk()
                ->assertSee('Invite people')->assertDontSee('<details class="invite-panel" id="invite"  open >', false);

            $this->followingRedirects()->post(route($route.'.store'), ['people' => [['first_name' => 'Zoe', 'last_name' => 'Tan', 'email' => $taken] + $extra]])
                ->assertOk()->assertSee('<details class="invite-panel" id="invite"  open >', false)->assertSee('value="Zoe"', false);
        }
    }
}
