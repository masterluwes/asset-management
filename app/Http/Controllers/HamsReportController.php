<?php

namespace App\Http\Controllers;

use App\Helpers\HamsRoomContents;
use App\Helpers\HamsTime;
use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** What the assets are worth, which warranties are about to end, and lists to print for work on paper. */
class HamsReportController extends Controller
{
    use ResolvesHamsProperty;

    private const WARRANTY_DAYS = 90;

    /** Property Admin only: money is not shown to Staff or Maintenance here. */
    public function value(): View
    {
        $property = $this->propertyId(['property']);
        $today = Carbon::parse(HamsTime::today());
        $assets = DB::table('assets')->join('status_labels', 'status_labels.id', '=', 'assets.status_id')->where('status_labels.archived', 0)
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')->where('assets.hams_mistake', false)
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')->where('room.hams_type', 'room'))
            ->get(['assets.*', 'models.name as model', 'categories.name as type', 'room.hams_room_number as room'])
            ->each(function ($asset) {
                $asset->value = HamsAssetRecordController::currentValue($asset)['amount'] ?? null;
                $asset->warranty_ends = $asset->purchase_date && $asset->warranty_months
                    ? Carbon::parse($asset->purchase_date)->addMonths((int) $asset->warranty_months)->startOfDay() : null;
            });

        return view('hams.reports.value', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'total' => $assets->count(),
            'cost' => $assets->sum('purchase_cost'),
            'value' => $assets->sum('value'),
            'noCost' => $assets->whereNull('purchase_cost')->count(),
            // A cost without a purchase date or useful life has no current value, so it is not in the second total.
            'noValue' => $assets->whereNotNull('purchase_cost')->whereNull('value')->count(),
            'types' => $assets->groupBy('type')->map(fn ($same, $type) => (object) ['name' => $type, 'count' => $same->count(),
                'cost' => $same->sum('purchase_cost'), 'value' => $same->sum('value')])->sortBy([['cost', 'desc'], ['name', 'asc']])->values(),
            'warranties' => $assets->filter(fn ($asset) => $asset->warranty_ends && $asset->warranty_ends->betweenIncluded($today, $today->copy()->addDays(self::WARRANTY_DAYS)))
                ->sortBy(fn ($asset) => $asset->warranty_ends->toDateString())->values(),
            'days' => self::WARRANTY_DAYS,
        ]);
    }

    /** A list of rooms, or a blank inspection form per room, of one floor or the whole property. */
    public function sheets(Request $request): View
    {
        $property = $this->propertyFor('inspect_rooms');
        $company = DB::table('companies')->where('id', $property)->first(['name', 'property_code', 'hams_inspection_interval_days']);
        $floors = DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->whereNull('deleted_at')
            ->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']);
        $floor = $floors->firstWhere('id', $request->integer('floor'));
        $forms = $request->query('print') === 'forms';
        // Every room's form at once would be hundreds of pages, so forms are printed a floor at a time.
        $floor ??= $forms ? $floors->first() : null;
        $rooms = HamsInspectionController::rooms($property, $floor?->id, $company->hams_inspection_interval_days, ! $forms);
        $assets = $forms ? HamsInspectionController::assetQuery($property)->whereIn('assets.location_id', $rooms->pluck('id'))->addSelect('assets.location_id')
            ->orderBy('categories.name')->orderBy('assets.asset_tag')->get()
            ->sortBy(fn ($asset) => HamsRoomContents::areaOrder($asset->area ?: null))->groupBy('location_id') : collect();

        return view('hams.reports.sheets', [
            'property' => $company, 'floors' => $floors, 'floor' => $floor, 'forms' => $forms, 'assets' => $assets,
            'rooms' => $forms ? $rooms->where('asset_count', '>', 0) : $rooms,
        ]);
    }
}
