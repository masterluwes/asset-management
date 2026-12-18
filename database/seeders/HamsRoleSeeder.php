<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Local test accounts: one per HAMS role, plus the demo Property Admins of AEON COMPLEX and NU BALIWAG.
 * A new account's password is "password"; an existing account keeps its password.
 * Run with: php artisan db:seed --class=HamsRoleSeeder
 *
 * HAMS signs in by email, so each account's Snipe-IT username is its email address.
 * Every role is a permission group with no Snipe-IT permissions. The property-side
 * accounts work at their demo property ("Harbor House" HBR, "AEON COMPLEX" AEON-MNL or "NU BALIWAG" NU-BWLG),
 * unless they already work at another HAMS property; Super Admin has none.
 *
 * It also adds the archived status "Retired" that retiring an asset uses, when there is none yet;
 * a fresh install only has Snipe-IT's "Archived".
 *
 * The break-glass system account (the Snipe-IT superuser) is not seeded: create it with
 * php artisan snipeit:create-admin and a strong password.
 */
class HamsRoleSeeder extends Seeder
{
    public function run(): void
    {
        // Demo property => the property code it gets when it has none.
        $properties = ['Harbor House' => 'HBR', 'AEON COMPLEX' => 'AEON-MNL', 'NU BALIWAG' => 'NU-BWLG'];
        $accounts = [
            ['Super Admin', 'superadmin@hams.test', 'Super', 'Admin', null],
            ['Property Admin', 'propertyadmin@hams.test', 'Property', 'Admin', 'Harbor House'],
            ['Staff', 'staff@hams.test', 'Staff', 'Member', 'Harbor House'],
            ['Maintenance Personnel', 'maintenance@hams.test', 'Maintenance', 'Personnel', 'Harbor House'],
            ['Property Admin', 'aeon@hams.test', 'aeon', 'complex', 'AEON COMPLEX'],
            ['Property Admin', 'ejay@hams.test', 'Ejay', 'Staff', 'AEON COMPLEX'],
            ['Property Admin', 'angelo@hams.test', 'Angelo', 'PA', 'NU BALIWAG'],
        ];

        foreach ($properties as $name => $code) {
            $property = Company::firstOrCreate(['name' => $name]);
            // Without a property code it is not a HAMS property, and the property roles would get 403 on every HAMS page.
            if ($property->property_code === null) {
                DB::table('companies')->where('id', $property->id)->update(['property_code' => $this->freeCode($code), 'property_active' => true]);
            }
            $properties[$name] = $property->id;
        }

        foreach ($accounts as [$groupName, $email, $firstName, $lastName, $propertyName]) {
            $user = User::where('username', $email)->first() ?? User::factory()->withoutCompany()->create([
                'username' => $email,
                'email' => $email,
                'first_name' => $firstName,
                'last_name' => $lastName,
            ]);

            // Also clears superuser rights an older version of this seeder gave superadmin@hams.test.
            $user->forceFill(['permissions' => '{}'])->saveQuietly();
            $user->groups()->sync([Group::firstOrCreate(['name' => $groupName], ['permissions' => '{}'])->id]);
            // An account already working at a HAMS property keeps it, so a rerun after a pull doesn't move it to the empty demo property.
            if ($groupName === 'Super Admin') {
                $user->companies()->sync([]);
            } elseif (! $user->companies()->whereNotNull('property_code')->exists()) {
                $user->companies()->sync([$properties[$propertyName]]);
            }
            $user->syncLegacyCompanyIdMirror();
        }

        if (! Statuslabel::where('name', 'Retired')->exists()) {
            Statuslabel::forceCreate(['name' => 'Retired', 'deployable' => 0, 'pending' => 0, 'archived' => 1]);
        }
    }

    /** The code itself, or "HBR-2", "HBR-3"... when another property already uses it. */
    private function freeCode(string $base): string
    {
        $code = $base;
        for ($n = 2; DB::table('companies')->where('property_code', $code)->exists(); $n++) {
            $code = $base.'-'.$n;
        }

        return $code;
    }
}
