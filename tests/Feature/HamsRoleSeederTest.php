<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\HamsRoleSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The team's check after every pull: seed the four role accounts, sign in as each and open its real pages.
 */
class HamsRoleSeederTest extends TestCase
{
    public function test_every_seeded_role_lands_on_the_workspace_and_opens_its_pages()
    {
        DB::table('companies')->insert(['name' => 'Existing Hotel', 'property_code' => 'HBR', 'property_active' => true]);
        $this->seed(HamsRoleSeeder::class);
        $this->seed(HamsRoleSeeder::class);

        $harbor = DB::table('companies')->where('name', 'Harbor House')->get();
        $this->assertCount(1, $harbor);
        $this->assertSame(['HBR-2', 1], [$harbor[0]->property_code, (int) $harbor[0]->property_active]);

        $pages = [
            'superadmin' => ['/properties', '/properties/'.$harbor[0]->id, '/my-profile'],
            'propertyadmin' => ['/asset-registry', '/floors-and-rooms', '/inspections', '/my-profile'],
            'staff' => ['/room-assets', '/floors-and-rooms', '/inspections', '/my-profile'],
            'maintenance' => ['/floors-and-rooms', '/my-profile'],
        ];
        foreach ($pages as $account => $urls) {
            Auth::logout();
            $this->flushSession();
            $this->post('/login', ['username' => "$account@hams.test", 'password' => 'password'])->assertRedirect('/workspace');
            $this->get('/workspace')->assertOk();
            foreach ($urls as $url) {
                // Every page shares the shell: the property card and the account menu.
                $this->get($url)->assertOk()->assertSee('class="property-card"', false)->assertSee('id="account"', false);
            }
        }
    }

    public function test_a_rerun_keeps_an_account_at_the_property_it_already_works_at()
    {
        $this->seed(HamsRoleSeeder::class);
        $hotel = DB::table('companies')->insertGetId(['name' => 'Manila Hotel', 'property_code' => 'MNL', 'property_active' => true]);
        $staff = User::where('username', 'staff@hams.test')->first();
        $staff->companies()->sync([$hotel]);

        $this->seed(HamsRoleSeeder::class);

        $this->assertSame([$hotel], $staff->companies()->pluck('companies.id')->all());
        $this->assertSame('Harbor House', User::where('username', 'maintenance@hams.test')->first()->companies()->value('name'));
    }

    public function test_seeds_the_aeon_and_nu_baliwag_property_admins()
    {
        $this->seed(HamsRoleSeeder::class);
        $this->seed(HamsRoleSeeder::class);

        $this->assertSame(['AEON-MNL', 'NU-BWLG'], DB::table('companies')->whereIn('name', ['AEON COMPLEX', 'NU BALIWAG'])
            ->where('property_active', 1)->orderBy('name')->pluck('property_code')->all());
        $accounts = ['aeon' => 'AEON COMPLEX', 'ejay' => 'AEON COMPLEX', 'angelo' => 'NU BALIWAG'];
        // Checked before anyone signs in: a signed-in property user only sees the users of its own property.
        foreach ($accounts as $account => $property) {
            $user = User::where('username', "$account@hams.test")->sole();
            $this->assertSame('property', $user->hamsRole());
            $this->assertSame([$property], $user->companies()->pluck('name')->all());
        }
        foreach ($accounts as $account => $property) {
            Auth::logout();
            $this->flushSession();
            $this->post('/login', ['username' => "$account@hams.test", 'password' => 'password'])->assertRedirect('/workspace');
            $this->get('/asset-registry')->assertOk()->assertSee($property);
        }
    }

    public function test_seeds_the_retired_status_once()
    {
        $this->seed(HamsRoleSeeder::class);
        $this->seed(HamsRoleSeeder::class);

        $this->assertSame(1, DB::table('status_labels')->where('name', 'Retired')
            ->where('archived', 1)->where('deployable', 0)->where('pending', 0)->count());
    }

    public function test_the_break_glass_account_opens_user_access_without_the_hams_menu()
    {
        $this->actingAs(User::factory()->superuser()->create())->get(route('hams.access.index'))->assertOk()
            ->assertSee('workspace no-rail', false)->assertDontSee('hams-navigation')->assertSee('id="account"', false);
    }
}
