<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * One local test account per HAMS role. Every password is "password".
 * Run with: php artisan db:seed --class=HamsRoleSeeder
 */
class HamsRoleSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            'superadmin@hams.test' => ['Super', 'Admin', null],
            'propertyadmin@hams.test' => ['Property', 'Admin', 'Property Admin'],
            'staff@hams.test' => ['Staff', 'Member', 'Staff'],
            'maintenance@hams.test' => ['Maintenance', 'Personnel', 'Maintenance Personnel'],
        ];

        foreach ($accounts as $email => [$first, $last, $groupName]) {
            if (User::where('username', $email)->exists()) {
                continue;
            }

            // HAMS signs in by email, so the Snipe-IT username is the email address.
            $user = User::factory()->create([
                'username' => $email,
                'email' => $email,
                'first_name' => $first,
                'last_name' => $last,
                'permissions' => $groupName ? '{}' : '{"superuser":"1"}',
            ]);

            if ($groupName) {
                $user->groups()->attach(Group::firstOrCreate(['name' => $groupName], ['permissions' => '{}']));
            }
        }
    }
}
