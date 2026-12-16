<?php

namespace Tests\Feature;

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
                $this->get($url)->assertOk();
            }
        }
    }
}
