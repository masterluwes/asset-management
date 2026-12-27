<?php

namespace App\Http\Controllers;

use App\Helpers\HamsCatalog;
use App\Helpers\HamsRoomContents;
use App\Helpers\HamsRoomTypes;
use App\Helpers\HamsTime;
use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Assets that an inspector finds in a room but not on its list. They are added from the inspector's own open checklist,
 * only into that room, and the Property Admin checks them afterwards on "Added by staff".
 */
class HamsFoundAssetController extends HamsInspectionController
{
    use ResolvesHamsProperty;

    /** What to add: what the room still lacks first, then any asset type by name; with ?type, the details of one. */
    public function create(Request $request, int $checklist): View|RedirectResponse
    {
        [$property, $checklist, $room] = $this->openRoom($checklist);
        $contents = HamsRoomContents::of($property, collect([$room]))[$room->id];
        $type = HamsCatalog::types($property)->where('categories.id', $request->integer('type'))->first(['categories.id', 'categories.name', 'categories.hams_area']);
        // Without a department there is no tag, so staff hear that here and not after filling in the form.
        $ownDepartment = HamsDepartmentController::choices($property)->where('id', auth()->user()->department_id)->exists();
        $departments = HamsCatalog::departments($property);
        $canAdd = fn (int $type) => $ownDepartment || isset($departments[$type]);
        if ($type && ! $canAdd($type->id)) {
            return to_route('hams.inspections.add', $checklist->id)->withErrors(['type' => trans('hams/inspections.add_no_department')]);
        }
        if (! $type) {
            return view('hams.inspections.add', ['checklist' => $checklist, 'room' => $room, 'canAdd' => $canAdd,
                'usual' => $contents->where('wanted', '>', 0)->sortBy(fn ($row) => $row->to_add === 0)->values(),
                'types' => HamsCatalog::types($property)->whereExists(fn ($query) => $query->from('models')->whereColumn('models.category_id', 'categories.id')->whereNull('models.deleted_at'))
                    ->orderBy('categories.name')->get(['categories.id', 'categories.name']),
                'here' => $contents->filter(fn ($row) => $row->assets->isNotEmpty())->pluck('type_id')->flip()]);
        }
        $row = $contents->firstWhere(fn ($row) => $row->type_id === $type->id && $row->to_add > 0) ?? $contents->firstWhere('type_id', $type->id);
        $models = HamsCatalog::models($property)->where('models.category_id', $type->id)->orderBy('models.name')->get(['models.id', 'models.name', 'categories.name as type']);
        abort_if($models->isEmpty(), 404);

        return view('hams.inspections.add-details', [
            'checklist' => $checklist, 'room' => $room, 'type' => $type, 'models' => $models,
            'model' => $row->model_id ?? (HamsRoomTypes::usualModel($models) ?? $models->first())->id,
            'area' => $row->area ?? null,
            'number' => ($row?->assets->count() ?? 0) + 1,
            'elsewhere' => self::elsewhere($property, $type->id, $room->id),
        ]);
    }

    /** Adds the asset to the room and to the open checklist in one step; sending the same form twice adds it once. */
    public function store(Request $request, int $checklist): RedirectResponse
    {
        [$property, $checklist, $room] = $this->openRoom($checklist);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'source' => ['required', 'in:new,moved,unsure'],
            'type' => ['required', 'integer'],
            'model' => ['required', 'integer'],
            'area' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
            'asset' => ['nullable', 'required_if:source,moved', 'integer'],
            'serial' => ['nullable', 'string', 'max:191'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.HamsAssetController::PHOTO_KB],
        ], ['source.*' => trans('hams/inspections.add_source_required'), 'asset.*' => trans('hams/inspections.add_from_required')]);
        if (! HamsCatalog::models($property)->where('models.id', $data['model'])->where('models.category_id', $data['type'])->exists()) {
            throw ValidationException::withMessages(['model' => trans('hams/assets.model_invalid')]);
        }

        $found = DB::transaction(function () use ($property, $checklist, $room, $data, $request) {
            // Locked, so two taps or two open tabs wait for each other.
            $open = DB::table('hams_room_checklists')->where('id', $checklist->id)->lockForUpdate()->first(['asset_ids']);
            if ($same = DB::table('hams_found_assets')->where('token', $data['token'])->where('checklist_id', $checklist->id)->value('id')) {
                return $same;
            }
            $from = null;
            if ($data['source'] === 'moved') {
                $asset = HamsAssetRecordController::asset($property, (int) $data['asset'], true);
                if ((int) DB::table('models')->where('id', $asset->model_id)->value('category_id') !== (int) $data['type']
                    || (int) $asset->location_id === $room->id || app(HamsAssetRecordController::class)->isRetired($asset)) {
                    throw ValidationException::withMessages(['asset' => trans('hams/inspections.add_from_required')]);
                }
                $from = $asset->location_id;
                app(HamsAssetRecordController::class)->moveTo($property, $asset, $room->id, trans('hams/inspections.add_reason'));
            } else {
                HamsAssetController::ensureUniqueSerial($property, $data['serial'] ?? null);
                $asset = app(HamsAssetController::class)->registerOne($property, (int) $data['model'], $this->department($property, (int) $data['type']), $room->id,
                    ['serial' => ($data['serial'] ?? null) ?: null, 'hams_area' => ($data['area'] ?? null) ?: null], $request->file('photo'), trans('hams/inspections.add_reason'));
            }
            DB::table('hams_room_checklists')->where('id', $checklist->id)
                ->update(['asset_ids' => json_encode([...json_decode($open->asset_ids, true), $asset->id])]);
            // A move is complete as it is, and a Property Admin needs nobody to check.
            $checked = $data['source'] === 'moved' || auth()->user()->hamsCan('manage_assets');

            return DB::table('hams_found_assets')->insertGetId(['company_id' => $property, 'asset_id' => $asset->id, 'room_id' => $room->id,
                'checklist_id' => $checklist->id, 'token' => $data['token'], 'added_by' => auth()->id(), 'added_by_name' => auth()->user()->display_name,
                'source' => $data['source'], 'from_room_id' => $from, 'created_at' => now(),
                'checked_at' => $checked ? now() : null, 'checked_by' => $checked ? auth()->id() : null]);
        });

        return redirect()->route('hams.inspections.added', [$checklist->id, $found]);
    }

    public function added(int $checklist, int $found): View
    {
        [$property, $checklist, $room] = $this->openRoom($checklist);
        $added = DB::table('hams_found_assets as found')->join('assets', 'assets.id', '=', 'found.asset_id')->join('models', 'models.id', '=', 'assets.model_id')
            ->join('categories', 'categories.id', '=', 'models.category_id')->leftJoin('locations as origin', 'origin.id', '=', 'found.from_room_id')
            ->where('found.company_id', $property)->where('found.checklist_id', $checklist->id)->where('found.id', $found)
            ->first(['assets.asset_tag', 'categories.name as type', 'found.source', 'found.checked_at', 'origin.hams_room_number as origin']);
        abort_unless($added, 404);

        return view('hams.inspections.added', ['checklist' => $checklist, 'room' => $room, 'added' => $added]);
    }

    /** "Added by staff": what the Property Admin still has to look at, oldest first. */
    public function review(): View
    {
        $property = $this->managedProperty();
        $found = self::unchecked($property)->join('assets', 'assets.id', '=', 'found.asset_id')->join('models', 'models.id', '=', 'assets.model_id')
            ->join('categories', 'categories.id', '=', 'models.category_id')->join('locations as room', 'room.id', '=', 'found.room_id')
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')->orderBy('found.id')
            ->get(['found.id', 'found.asset_id', 'found.added_by_name', 'found.source', 'found.created_at', 'found.room_id', 'assets.asset_tag', 'assets.model_id',
                'categories.id as type_id', 'categories.name as type', 'models.name as model', 'room.hams_room_number as room', 'floor.name as floor']);
        $elsewhere = $found->pluck('type_id')->unique()->mapWithKeys(fn (int $type) => [$type => self::elsewhere($property, $type, 0)]);
        foreach ($found as $row) {
            // Missing somewhere else is the likeliest place it came from, so those come first.
            $row->others = $elsewhere[$row->type_id]->where('location_id', '!=', $row->room_id)->sortBy(fn ($asset) => $asset->condition !== 'missing')->values();
            $row->missing = $row->others->firstWhere('condition', 'missing');
        }

        return view('hams.assets.added', ['found' => $found, 'canFix' => auth()->user()->hamsCan('retire_assets'),
            'models' => HamsCatalog::models($property)->orderBy('categories.name')->orderBy('models.name')->get(['models.id', 'models.name', 'categories.name as type'])->groupBy('type')]);
    }

    public function looksRight(int $found): RedirectResponse
    {
        $property = $this->managedProperty();
        $this->check($property, $this->found($property, $found));

        return to_route('hams.assets.added')->with('success', trans('hams/assets.added_checked'));
    }

    /** Puts a wrongly added asset right: it is one that was already registered, it is another kind, or it is not there. */
    public function fix(Request $request, int $found): RedirectResponse
    {
        $property = $this->propertyFor('retire_assets');
        $found = $this->found($property, $found);
        $data = $request->validate([
            'fix' => ['required', 'in:same,type,gone'],
            'asset' => ['nullable', 'required_if:fix,same', 'integer'],
            'model' => ['nullable', 'required_if:fix,type', 'integer'],
        ], ['fix.*' => trans('hams/assets.added_choose'), 'asset.*' => trans('hams/assets.added_choose_asset'), 'model.*' => trans('hams/assets.model_invalid')]);
        $records = app(HamsAssetRecordController::class);
        $message = DB::transaction(function () use ($property, $found, $data, $records) {
            $wrong = HamsAssetRecordController::asset($property, $found->asset_id, true);
            // Someone may have moved or retired it in the meantime; then there is nothing left to take away.
            if ($records->isRetired($wrong)) {
                $this->check($property, $found);

                return trans('hams/assets.added_checked');
            }
            $room = (int) $wrong->location_id;
            $message = trans('hams/assets.added_removed', ['tag' => $wrong->asset_tag]);
            if ($data['fix'] === 'same') {
                $real = HamsAssetRecordController::asset($property, (int) $data['asset'], true);
                if ($real->id === $wrong->id || $records->isRetired($real)
                    || DB::table('models')->where('id', $real->model_id)->value('category_id') !== DB::table('models')->where('id', $wrong->model_id)->value('category_id')) {
                    throw ValidationException::withMessages(['asset' => trans('hams/assets.added_choose_asset')]);
                }
                $records->moveTo($property, $real, $room, trans('hams/inspections.add_reason'));
                $message = trans('hams/assets.added_moved', ['tag' => $real->asset_tag]);
            }
            if ($data['fix'] === 'type') {
                $type = HamsCatalog::models($property)->where('models.id', $data['model'])->value('categories.id');
                if (! $type) {
                    throw ValidationException::withMessages(['model' => trans('hams/assets.model_invalid')]);
                }
                $right = app(HamsAssetController::class)->registerOne($property, (int) $data['model'], $this->department($property, $type), $room,
                    ['serial' => $wrong->serial, 'image' => $wrong->image], null, trans('hams/assets.added_instead_of', ['tag' => $wrong->asset_tag]));
                $message = trans('hams/assets.added_changed', ['tag' => $right->asset_tag]);
            }
            $records->retireAs($property, $wrong, 'mistake', null, HamsTime::today());
            // The replacement keeps the serial, so the removed record must not hold it too.
            $wrong->forceFill(['serial' => null])->save();
            $this->check($property, $found);

            return $message;
        });

        return to_route('hams.assets.added')->with('success', $message);
    }

    /** What staff added in the property and nobody has checked yet, as "found". */
    public static function unchecked(int $property): \Illuminate\Database\Query\Builder
    {
        return DB::table('hams_found_assets as found')->where('found.company_id', $property)->whereNull('found.checked_at');
    }

    private function found(int $property, int $id): object
    {
        $found = DB::table('hams_found_assets')->where('company_id', $property)->where('id', $id)->first(['id', 'asset_id']);
        if (! $found) {
            $this->logIfAnotherProperty('hams_found_assets', 'hams_found_assets', $id, $property);
            abort(404);
        }

        return $found;
    }

    private function check(int $property, object $found): void
    {
        DB::table('hams_found_assets')->where('company_id', $property)->where('id', $found->id)->whereNull('checked_at')
            ->update(['checked_at' => now(), 'checked_by' => auth()->id()]);
    }

    /**
     * The property, the user's own open checklist and its room, when the user may add assets there.
     *
     * @return array{int, object, object}
     */
    private function openRoom(int $checklist): array
    {
        $property = $this->propertyFor('inspect_rooms');
        $checklist = $this->ownChecklist($property, $checklist);
        abort_unless(self::canAddAssets($property), 403);
        abort_if(DB::table('hams_inspections')->where('checklist_id', $checklist->id)->exists(), 404);
        $this->inspectableRoom($property, $checklist->room_id);

        return [$property, $checklist, $this->room($checklist->room_id)];
    }

    /** The department that looks after an asset type. Staff are not asked: without one it is the inspector's own. */
    private function department(int $property, int $type): int
    {
        $department = HamsCatalog::departments($property)[$type]->id
            ?? HamsDepartmentController::choices($property)->where('id', auth()->user()->department_id)->value('id');
        if (! $department) {
            throw ValidationException::withMessages(['type' => trans('hams/inspections.add_no_department')]);
        }

        return (int) $department;
    }

    /** The property's assets of a type in every other room, by floor and room number. */
    private static function elsewhere(int $property, int $type, int $room): Collection
    {
        return HamsRoomContents::assets($property)->where('categories.id', $type)->where('assets.location_id', '!=', $room)
            ->join('locations as room', 'room.id', '=', 'assets.location_id')->where('room.hams_type', 'room')
            ->reorder('room.hams_room_number')->orderBy('assets.asset_tag')->addSelect('room.hams_room_number')->get();
    }
}
