<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * One local test account per HAMS role. Every password is "password".
 * Run with: php artisan db:seed --class=HamsRoleSeeder
 *
 * HAMS signs in by email, so each account's Snipe-IT username is its email address.
 * The property-side accounts all work at the demo property "Harbor House" (a Snipe-IT company).
 */
class HamsRoleSeeder extends Seeder
{
    public function run(): void
    {
        // Super Admin is a Snipe-IT superuser rather than a group member.
        $this->createAccount('superadmin@hams.test', 'Super', 'Admin', '{"superuser":"1"}');

        $groupAccounts = [
            'Property Admin' => ['propertyadmin@hams.test', 'Property', 'Admin'],
            'Staff' => ['staff@hams.test', 'Staff', 'Member'],
            'Maintenance Personnel' => ['maintenance@hams.test', 'Maintenance', 'Personnel'],
        ];

        $property = Company::firstOrCreate(['name' => 'Harbor House']);

        foreach ($groupAccounts as $groupName => [$email, $firstName, $lastName]) {
            $user = $this->createAccount($email, $firstName, $lastName, '{}');
            $user->groups()->syncWithoutDetaching(Group::firstOrCreate(['name' => $groupName], ['permissions' => '{}']));
            $user->companies()->sync([$property->id]);
            $user->syncLegacyCompanyIdMirror();
        }
    }

    /**
     * Returns the existing account or creates it, so the seeder can be re-run safely.
     */
    private function createAccount(string $email, string $firstName, string $lastName, string $permissions): User
    {
        return User::where('username', $email)->first() ?? User::factory()->withoutCompany()->create([
            'username' => $email,
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'permissions' => $permissions,
        ]);
    }
}
