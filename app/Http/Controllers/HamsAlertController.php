<?php

namespace App\Http\Controllers;

use App\Helpers\HamsAlerts;
use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Contracts\View\View;

/**
 * The alerts of the signed-in person (TI2-45). Opening the page counts as reading them; the new ones are still marked on it.
 */
class HamsAlertController extends Controller
{
    use ResolvesHamsProperty;

    public function index(): View
    {
        $user = auth()->user();
        $alerts = HamsAlerts::latest($user, $this->propertyId());
        $new = $alerts->whereNull('read_at')->pluck('id');
        $user->unreadNotifications()->whereIn('id', $new)->update(['read_at' => now()]);

        return view('hams.alerts.index', ['alerts' => $alerts, 'new' => $new->flip()]);
    }
}
