<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Searchable asset list of the signed-in user's property. View only for every HAMS role.
 */
class HamsAssetController extends Controller
{
    use ResolvesHamsProperty;

    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $property = $this->propertyId();
        $filters = [
            'floor' => $request->integer('floor') ?: null,
            'room' => $request->integer('room') ?: null,
            'type' => $request->integer('type') ?: null,
            'status' => $request->integer('status') ?: null,
            'q' => trim(preg_replace('/\s+/', ' ', (string) $request->string('q')->limit(100, ''))),
        ];

        $assets = DB::table('assets')
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')
            // Rooms and floors of other properties never join, so their ids simply match nothing.
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')
                ->where('room.hams_type', 'room')->where('room.company_id', $property))
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->when($filters['floor'], fn ($query, $id) => $query->where('floor.id', $id))
            ->when($filters['room'], fn ($query, $id) => $query->where('room.id', $id))
            ->when($filters['type'], fn ($query, $id) => $query->where('categories.id', $id))
            ->when($filters['status'], fn ($query, $id) => $query->where('assets.status_id', $id),
                fn ($query) => $query->where(fn ($q) => $q->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0)))
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $needle = '%'.addcslashes(str_replace(' ', '', $filters['q']), '%_\\').'%';
                $query->where(function ($match) use ($needle) {
                    foreach (['assets.asset_tag', 'assets.serial', 'assets.hams_old_label'] as $column) {
                        $match->orWhereRaw("REPLACE($column, ' ', '') LIKE ?", [$needle]);
                    }
                });
            })
            // Unplaced assets last; then floor order, room in natural order (shorter numbers first), tag.
            ->orderByRaw('floor.id IS NULL')->orderBy('floor.hams_sort_order')->orderBy('floor.name')
            ->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')->orderBy('assets.id')
            ->select([
                'assets.id', 'assets.asset_tag', 'assets.serial', 'assets.hams_old_label', 'assets.name',
                'models.name as model', 'categories.name as type', 'status_labels.name as status',
                'status_labels.archived as retired', 'room.hams_room_number as room', 'room.name as room_name',
                'floor.name as floor',
            ])
            ->paginate(self::PER_PAGE)->withQueryString();

        $locations = DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')->whereNull('deleted_at');

        return view('hams.assets.index', [
            'assets' => $assets,
            'filters' => $filters,
            'floors' => (clone $locations)->where('hams_type', 'floor')->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']),
            'rooms' => $locations->where('hams_type', 'room')->orderByRaw('LENGTH(hams_room_key)')->orderBy('hams_room_key')
                ->get(['id', 'parent_id', 'hams_room_number', 'name']),
            'types' => DB::table('categories')->where('category_type', 'asset')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'statuses' => DB::table('status_labels')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'archived']),
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
        ]);
    }
}
