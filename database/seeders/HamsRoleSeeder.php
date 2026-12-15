<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * One local test account per HAMS role. Every password is "password".
 * Run with: php artisan db:seed --class=HamsRoleSeeder
 *
 * HAMS signs in by email, so each account's Snipe-IT username is its email address.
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

        foreach ($groupAccounts as $groupName => [$email, $firstName, $lastName]) {
            $this->createAccount($email, $firstName, $lastName, '{}')
                ->groups()
                ->syncWithoutDetaching(Group::firstOrCreate(['name' => $groupName], ['permissions' => '{}']));
        }
    }

    /**
     * Returns the existing account or creates it, so the seeder can be re-run safely.
     */
    private function createAccount(string $email, string $firstName, string $lastName, string $permissions): User
    {
        return User::where('username', $email)->first() ?? User::factory()->create([
            'username' => $email,
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'permissions' => $permissions,
        ]);
    }
}
