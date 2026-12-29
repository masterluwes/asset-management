<?php

namespace App\Helpers;

use App\Http\Controllers\HamsInspectionController;
use App\Models\CompanyableScope;
use App\Models\User;
use App\Notifications\HamsRepairAlert;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification as Alert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Alerts between Staff and Maintenance about repairs (TI2-45): under the bell for both, and by e-mail to Maintenance,
 * who may not have HAMS open. Call these after the change is saved.
 */
class HamsAlerts
{
    /** New problems, for Maintenance: one alert however many an inspection found. */
    public static function reported(int $property, array $assets): void
    {
        self::send($property, 'reported', $assets, 'maintenance');
    }

    /** Staff found that the repair did not work. */
    public static function reopened(int $property, int $asset): void
    {
        self::send($property, 'reopened', [$asset], 'maintenance');
    }

    /** Fixed, for Staff to check. */
    public static function fixed(int $property, int $asset): void
    {
        self::send($property, 'fixed', [$asset], 'staff');
    }

    /** "Room 301, Television" or "Room 301: 3 problems". */
    public static function title(array $alert): string
    {
        $room = $alert['room'] ? trans('hams/dashboard.room').' '.$alert['room'] : null;
        if ($alert['count'] > 1) {
            return implode(': ', array_filter([$room, trans_choice('hams/alerts.problems', $alert['count'], ['count' => $alert['count']])]));
        }

        return implode(', ', array_filter([$room, $alert['asset_name']]));
    }

    /** "Ana Cruz reported a problem." and, for a Property Admin who gets it in place of someone, what to do. */
    public static function text(array $alert): string
    {
        $nobody = $alert['nobody'] ?? null;

        return trans('hams/alerts.kinds.'.$alert['kind'].($nobody && $alert['kind'] === 'fixed' ? '_nobody' : ''), ['name' => $alert['by']])
            .($nobody ? ' '.trans('hams/alerts.nobody.'.$nobody) : '');
    }

    public static function url(array $alert): string
    {
        return $alert['count'] > 1 && $alert['room_id'] ? route('hams.assets.rooms', ['room' => $alert['room_id']]) : route('hams.assets.show', $alert['asset']);
    }

    /**
     * A person's alerts of the property they work at now, newest first.
     *
     * @return Collection<int, DatabaseNotification>
     */
    public static function latest(User $user, int $property): Collection
    {
        return $user->notifications()->where('type', HamsRepairAlert::class)->where('data->property', $property)->limit(50)->get();
    }

    public static function unread(User $user): int
    {
        $property = request()->attributes->get('hamsCompanyIds', [])[0] ?? null;

        return $property ? $user->unreadNotifications()->where('type', HamsRepairAlert::class)->where('data->property', $property)->count() : 0;
    }

    /** @param  array<int, int>  $assets */
    private static function send(int $property, string $kind, array $assets, string $role): void
    {
        if ($assets === []) {
            return;
        }
        $asset = DB::table('assets')->where('assets.id', $assets[0])->where('assets.company_id', $property)
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')->where('room.hams_type', 'room'))
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->first(['assets.id', 'assets.name', 'models.name as model', 'room.id as room_id', 'room.hams_room_number as room']);
        $repair = HamsRepairs::open($property)->where('asset_id', $asset->id)->first();
        [$people, $nobody] = self::people($property, $role);
        $alert = new HamsRepairAlert([
            'kind' => $kind, 'property' => $property, 'by' => HamsRepairs::me(), 'count' => count($assets),
            'asset' => (int) $asset->id, 'asset_name' => $asset->name ?: $asset->model, 'room_id' => $asset->room_id ? (int) $asset->room_id : null, 'room' => $asset->room,
            'note' => count($assets) > 1 ? null : ($kind === 'fixed' ? $repair?->fixed_note : ($repair?->problem ?: HamsInspectionController::latestConditions($property)->where('r.asset_id', $asset->id)->value('condition_note'))),
            'urgent' => (bool) $repair?->urgent, 'nobody' => $nobody ? $role : null,
        ]);
        Notification::sendNow($people, $alert, ['database']);
        if ($role === 'maintenance') {
            self::email($people, $alert);
        }
    }

    /**
     * Everyone of the property who does this work except the one who made the change; without any, the Property Admins.
     *
     * @return array{Collection<int, User>, bool} the people, and whether nobody does this work
     */
    private static function people(int $property, string $role): array
    {
        // The company scope of the signed-in user is replaced by the property itself.
        $all = User::withoutGlobalScope(CompanyableScope::class)->where('activated', 1)->with('groups')
            ->whereIn('id', DB::table('company_user')->where('company_id', $property)->select('user_id'))->get();
        $people = $all->filter(fn (User $user) => $user->hasHamsAccess([$role]));

        $nobody = $people->isEmpty();

        return [($nobody ? $all->filter(fn (User $user) => $user->hamsRole() === 'property') : $people)
            ->reject(fn (User $user) => $user->id === auth()->id())->values(), $nobody];
    }

    /** After the page is sent, so a slow or broken mail server never holds up or undoes the change. */
    private static function email(Collection $people, Alert $alert): void
    {
        dispatch(function () use ($people, $alert) {
            foreach ($people->filter(fn (User $user) => filled($user->email)) as $user) {
                rescue(fn () => Notification::sendNow($user, $alert, ['mail']));
            }
        })->afterResponse();
    }
}
