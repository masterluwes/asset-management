<?php

namespace App\Helpers;

use App\Http\Controllers\HamsDepartmentController;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The guide for a new property: five steps on the pages that already exist, in the order they depend on each other.
 * It disappears by itself when every step is done.
 */
class HamsSetup
{
    /**
     * The steps for a Property Admin (of the whole property, not of one department) whose property is not set up yet,
     * or null when there is nothing to guide.
     *
     * @return array{name: string, steps: array<string, array{url: string, done: bool}>, current: string}|null
     */
    public static function guide(?User $user): ?array
    {
        $ids = request()->attributes->get('hamsCompanyIds', []);
        if ($user?->hamsRole() !== 'property' || count($ids) !== 1 || $user->department_id || ! $user->hamsCan('manage_rooms')) {
            return null;
        }
        $property = (int) $ids[0];
        $registered = DB::table('assets')->where('company_id', $property)->whereNull('deleted_at')->exists();
        $done = [
            'departments' => $registered || HamsDepartmentController::choices($property)->exists(),
            'types' => $registered || DB::table('hams_room_classes')->join('hams_room_class_items as item', 'item.room_class_id', '=', 'hams_room_classes.id')->where('company_id', $property)->exists(),
            'rooms' => $registered || DB::table('locations')->where('company_id', $property)->where('hams_type', 'room')->whereNull('deleted_at')->exists(),
            'register' => $registered,
            'team' => DB::table('company_user')->where('company_id', $property)->where('user_id', '!=', $user->id)->exists(),
        ];
        $current = array_search(false, $done, true);
        if ($current === false) {
            return null;
        }
        $urls = ['departments' => 'hams.departments.index', 'types' => 'hams.locations.classes.index', 'rooms' => 'hams.locations.index',
            'register' => 'hams.assets.create-by-class', 'team' => 'hams.users.index'];

        return [
            'name' => (string) DB::table('companies')->where('id', $property)->value('name'),
            'steps' => collect($urls)->map(fn (string $route, string $step) => ['url' => route($route), 'done' => $done[$step]])->all(),
            'current' => $current,
        ];
    }
}
