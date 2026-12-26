<?php

namespace App\Helpers;

use App\Http\Controllers\HamsInspectionController;
use App\Http\Controllers\HamsRoomClassController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What rooms hold next to what their room type usually has, counted per asset type and area. A room type is only a
 * starting list: a room may have more ("extra in this room") or less, and "This room has none" says so on purpose.
 */
class HamsRoomContents
{
    /**
     * One row per asset type and area of each room, in the order one walks through a room.
     *
     * @param  Collection<int, object>  $rooms  rooms of one property, with id and hams_room_class_id
     * @return Collection<int, Collection<int, object>> by room id: type_id, type, area, model_id, wanted, models, assets, to_add, extra and none
     */
    public static function of(int $property, Collection $rooms): Collection
    {
        $holds = HamsRoomClassController::items($rooms->pluck('hams_room_class_id')->filter()->unique()->values()->all())->groupBy('room_class_id');
        $assets = self::assets($property)->whereIn('assets.location_id', $rooms->pluck('id'))->get()->groupBy('location_id');
        $marks = DB::table('hams_room_none')->join('categories', 'categories.id', '=', 'hams_room_none.category_id')
            ->where('company_id', $property)->whereIn('room_id', $rooms->pluck('id'))
            ->get(['hams_room_none.*', 'categories.name as type'])->groupBy('room_id');

        return $rooms->mapWithKeys(fn (object $room) => [$room->id => self::rows(
            $holds->get($room->hams_room_class_id, collect()), $assets->get($room->id, collect()), $marks->get($room->id, collect()))]);
    }

    private static function rows(Collection $holds, Collection $assets, Collection $marks): Collection
    {
        $key = fn (object $row) => $row->type_id.'|'.$row->area;
        $wanted = $holds->groupBy($key);
        // An asset without an area counts where the room type has that kind of asset.
        $areas = $holds->pluck('area', 'type_id');
        $present = $assets->each(function (object $asset) use ($areas) {
            $asset->area = $asset->area ?: ($areas[$asset->type_id] ?? '');
        })->groupBy($key);
        $none = $marks->keyBy(fn (object $mark) => $mark->category_id.'|'.$mark->area);

        return $wanted->keys()->merge($present->keys())->merge($none->keys())->unique()->map(function (string $row) use ($wanted, $present, $none) {
            [$type, $area] = explode('|', $row, 2);
            $held = $wanted->get($row, collect());
            $assets = $present->get($row, collect())->values();
            $mark = $none->get($row);
            $usual = (int) $held->sum('quantity');

            return (object) ['type_id' => (int) $type, 'type' => $held->first()->type ?? $assets->first()->type ?? $mark->type, 'area' => $area ?: null,
                'model_id' => $held->first()->model_id ?? null, 'wanted' => $usual,
                // Every usual asset as its model id, one entry per piece.
                'models' => $held->flatMap(fn (object $item) => array_fill(0, (int) $item->quantity, (int) $item->model_id))->all(), 'assets' => $assets, 'none' => $mark,
                'to_add' => max(0, $usual - ($mark->quantity ?? 0) - $assets->count()),
                // A room without a room type has nothing usual, so nothing in it is extra either.
                'extra' => $wanted->isEmpty() ? 0 : max(0, $assets->count() - $usual)];
        })->sortBy([fn ($a, $b) => self::areaOrder($a->area) <=> self::areaOrder($b->area), fn ($a, $b) => strcasecmp($a->type, $b->type)])->values();
    }

    private static function areaOrder(?string $area): int
    {
        return $area === null ? count(HamsRoomTypes::AREAS) : (int) array_search($area, HamsRoomTypes::AREAS, true);
    }

    /** The property's assets that are not retired, each with its area and latest inspection result, shorter tags first. */
    public static function assets(int $property): \Illuminate\Database\Query\Builder
    {
        $prefix = DB::getTablePrefix();

        return DB::table('assets')->join('models', 'models.id', '=', 'assets.model_id')->join('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->leftJoinSub(HamsInspectionController::latestConditions($property), 'latest', 'latest.asset_id', '=', 'assets.id')
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')
            ->where(fn ($query) => $query->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0))
            ->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')
            ->select(['assets.id', 'assets.asset_tag', 'assets.location_id', 'models.name as model', 'categories.id as type_id', 'categories.name as type',
                'status_labels.name as status', 'status_labels.pending', 'status_labels.deployable', 'latest.condition', 'latest.condition_note', 'latest.condition_at',
                DB::raw("COALESCE({$prefix}assets.hams_area, {$prefix}categories.hams_area, '') as area")]);
    }
}
