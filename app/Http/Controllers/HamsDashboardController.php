<?php

namespace App\Http\Controllers;

use App\Actions\Hams\BuildPropertyDashboardAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The first page of a Property Admin, Staff or Maintenance Personnel account: what needs action today. */
class HamsDashboardController extends Controller
{
    public function show(Request $request, int $property): View
    {
        $user = $request->user();
        $isAdmin = $user->hamsRole() === 'property';
        $seesActivity = $user->hasHamsAccess(['property', 'staff']);
        $activity = $seesActivity ? BuildPropertyDashboardAction::activity($property) : collect();
        // New since this user last opened Recent activity; their own work is not news. Everything is old on a first look.
        $seen = $user->hams_activity_seen_at;
        $name = $user->display_name ?: $user->getFullNameAttribute();
        $activity->each(function ($item) use ($seen, $name) {
            $item->isNew = $seen && $item->created_at > $seen && $item->actor_name !== $name;
        });

        $tabs = ['action', 'rooms', ...($seesActivity ? ['activity'] : [])];
        $tab = in_array($request->query('show'), $tabs, true) ? $request->query('show') : 'action';
        if ($seesActivity && ($tab === 'activity' || ! $seen)) {
            DB::table('users')->where('id', $user->id)->update(['hams_activity_seen_at' => now()]);
        }

        return view('hams.dashboard', [
            'dashboard' => BuildPropertyDashboardAction::run($property, ! $isAdmin, $isAdmin ? null : $user->id),
            'activity' => $activity,
            'tabs' => $tabs,
            'tab' => $tab,
        ]);
    }
}
