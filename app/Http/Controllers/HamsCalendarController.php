<?php

namespace App\Http\Controllers;

use App\Actions\Hams\BuildPropertyCalendarAction;
use App\Helpers\HamsTime;
use App\Http\Traits\ResolvesHamsProperty;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The calendar of the signed-in user's property: one month, and everything of the chosen day. Read only.
 */
class HamsCalendarController extends Controller
{
    use ResolvesHamsProperty;

    public function index(Request $request): View
    {
        $property = $this->propertyId();
        $user = $request->user();
        // Only what the role may open elsewhere: inspections need their right, and asset records are the ones in History.
        $kinds = array_keys(array_filter([
            'due' => $user->hamsCan('inspect_rooms'),
            'done' => $user->hamsCan('inspect_rooms'),
            'repair' => true,
            'warranty' => true,
            'records' => $user->hasHamsAccess(['property', 'staff']),
        ]));
        $show = in_array($request->query('show'), $kinds, true) ? $request->query('show') : null;

        $today = CarbonImmutable::parse(HamsTime::today());
        $day = $this->date($request->query('day'), '/^20\d\d-\d\d-\d\d$/');
        // The month and year lists send two values; every link sends them as one.
        $asked = $request->query('month');
        if (is_string($asked) && is_string($request->query('year'))) {
            $asked = $request->query('year').'-'.$asked;
        }
        $month = $day ?? $this->date($asked, '/^20\d\d-\d\d$/') ?? $today;
        $day ??= $month->isSameMonth($today) ? $today : null;

        return view('hams.calendar.index', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'kinds' => $kinds,
            'show' => $show,
            'today' => $today,
            'month' => $month->startOfMonth(),
            'day' => $day,
            'years' => range(min($month->year, $today->year - 5), max($month->year, $today->year + 5)),
            'days' => BuildPropertyCalendarAction::run($property, $month, $show ? [$show] : $kinds),
        ]);
    }

    /** A date from the address bar, or null when it is not a real one. */
    private function date(mixed $value, string $format): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match($format, $value)) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value.'-01'));

        return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day) : null;
    }
}
