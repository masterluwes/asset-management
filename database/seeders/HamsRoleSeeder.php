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
 * Every role is a permission group with no Snipe-IT permissions. The property-side
 * accounts work at the active demo property "Harbor House" (code HBH, a Snipe-IT company); Super Admin has none.
 *
 * The break-glass system account (the Snipe-IT superuser) is not seeded: create it with
 * php artisan snipeit:create-admin and a strong password.
 */
class HamsRoleSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            'Super Admin' => ['superadmin@hams.test', 'Super', 'Admin'],
            'Property Admin' => ['propertyadmin@hams.test', 'Property', 'Admin'],
            'Staff' => ['staff@hams.test', 'Staff', 'Member'],
            'Maintenance Personnel' => ['maintenance@hams.test', 'Maintenance', 'Personnel'],
        ];

        // A property code makes it a real HAMS property, so the asset, room and inspection pages open instead of the
        // preview. An existing code is kept: once the property has people or assets the database locks it.
        $property = Company::firstOrCreate(['name' => 'Harbor House']);
        $property->forceFill(['property_code' => $property->property_code ?? 'HBH', 'property_active' => true])->saveQuietly();

        foreach ($accounts as $groupName => [$email, $firstName, $lastName]) {
            $user = User::where('username', $email)->first() ?? User::factory()->withoutCompany()->create([
                'username' => $email,
                'email' => $email,
                'first_name' => $firstName,
                'last_name' => $lastName,
            ]);

            // Also clears superuser rights an older version of this seeder gave superadmin@hams.test.
            $user->forceFill(['permissions' => '{}'])->saveQuietly();
            $user->groups()->sync([Group::firstOrCreate(['name' => $groupName], ['permissions' => '{}'])->id]);
            $user->companies()->sync($groupName === 'Super Admin' ? [] : [$property->id]);
            $user->syncLegacyCompanyIdMirror();
        }
    }
}
