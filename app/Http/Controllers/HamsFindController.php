<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Find a room or asset" in the top bar, and what a QR scanner reads. A scanner types the address in the label's QR code
 * (/hardware/{id}) and presses Enter, so that address opens the asset, like a scanned tag, serial or old label does.
 */
class HamsFindController extends Controller
{
    use ResolvesHamsProperty;

    private const SHOWN = 6;

    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        $property = $this->propertyId();
        $search = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 300)) : '';
        $exact = $this->exact($property, $search);
        $rooms = $exact ? collect() : $this->rooms($property, $search);
        $assets = $exact ? collect([$exact]) : $this->assets($property, $search);

        if ($request->wantsJson()) {
            return response()->json(['rooms' => $rooms->map(fn (object $room) => $this->room($room)), 'assets' => $assets->map(fn (object $asset) => $this->asset($asset))]);
        }

        $room = $rooms->firstWhere('hams_room_key', self::roomKey($search));
        if ($exact || (! $room && $rooms->isEmpty() && $assets->count() === 1)) {
            return to_route('hams.assets.show', $assets->first()->id);
        }
        if ($room) {
            return to_route('hams.locations.rooms.show', $room->id);
        }

        return to_route(auth()->user()->hamsRole() === 'property' ? 'hams.assets.index' : 'hams.assets.rooms', ['q' => mb_substr($search, 0, 100)]);
    }

    /** The id in an asset's QR code. */
    public static function scannedAsset(string $search): ?int
    {
        return preg_match('~/(?:hardware|asset-registry)/(\d{1,18})/?$~', $search, $found) ? (int) $found[1] : null;
    }

    /** "room 309" is a search for 309. */
    private static function roomKey(string $search): string
    {
        return HamsLocationController::roomKey((string) preg_replace('/^room\s+/i', '', $search));
    }

    /** The one asset with this QR code, tag, serial or old label. */
    private function exact(int $property, string $search): ?object
    {
        if ($search === '') {
            return null;
        }
        $scanned = self::scannedAsset($search);
        $found = $this->query($property)
            ->when($scanned, fn (Builder $query) => $query->where('assets.id', $scanned), fn (Builder $query) => $query
                ->where(fn (Builder $any) => $any->where('assets.asset_tag', $search)->orWhere('assets.serial', $search)->orWhere('assets.hams_old_label', $search)))
            ->limit(2)->get();

        return $found->count() === 1 ? $found->first() : null;
    }

    private function rooms(int $property, string $search): Collection
    {
        $key = self::roomKey($search);

        return $key === '' ? collect() : DB::table('locations as room')->where('room.company_id', $property)->where('room.hams_type', 'room')->whereNull('room.deleted_at')
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->where('room.hams_room_key', 'like', addcslashes($key, '%_\\').'%')
            ->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')->limit(self::SHOWN)
            ->get(['room.id', 'room.hams_room_number', 'room.hams_room_key', 'floor.name as floor']);
    }

    /** Every word must be in the asset's name, type, model, tag, serial, old label or room number. */
    private function assets(int $property, string $search): Collection
    {
        $words = array_filter(explode(' ', $search), fn (string $word) => $word !== '' && strcasecmp($word, 'room') !== 0);
        if (! $words) {
            return collect();
        }
        $query = $this->query($property)->where(fn (Builder $query) => $query->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0));
        foreach ($words as $word) {
            $query->where(function (Builder $any) use ($word) {
                foreach (['assets.asset_tag', 'assets.serial', 'assets.hams_old_label', 'assets.name', 'models.name', 'categories.name'] as $column) {
                    $any->orWhere($column, 'like', '%'.addcslashes($word, '%_\\').'%');
                }
                $any->orWhere('room.hams_room_key', HamsLocationController::roomKey($word));
            });
        }

        return $query->orderBy('assets.asset_tag')->limit(self::SHOWN)->get();
    }

    private function query(int $property): Builder
    {
        return DB::table('assets')->where('assets.company_id', $property)->whereNull('assets.deleted_at')->where('assets.hams_mistake', false)
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')->where('room.company_id', $property)->where('room.hams_type', 'room'))
            ->select(['assets.id', 'assets.asset_tag', 'assets.name', 'models.name as model', 'categories.name as type', 'room.hams_room_number as room']);
    }

    /** @return array{label: string, detail: string, url: string} */
    private function room(object $room): array
    {
        return [
            'label' => trans('hams/labels.room', ['room' => $room->hams_room_number]),
            'detail' => ctype_digit((string) $room->floor) ? trans('hams/assets.floor_label', ['floor' => $room->floor]) : (string) $room->floor,
            'url' => route('hams.locations.rooms.show', $room->id),
        ];
    }

    /** @return array{label: string, detail: string, url: string} */
    private function asset(object $asset): array
    {
        return [
            'label' => $asset->name ?: ($asset->type ?: $asset->model),
            'detail' => ($asset->room ? trans('hams/labels.room', ['room' => $asset->room]) : trans('hams/labels.no_room')).' · '.$asset->asset_tag,
            'url' => route('hams.assets.show', $asset->id),
        ];
    }
}
