<?php

namespace App\Http\Controllers;

use App\Helpers\HamsAlerts;
use App\Helpers\HamsPhotos;
use App\Helpers\HamsRepairs;
use App\Helpers\HamsRoomContents;
use App\Helpers\HamsTime;
use App\Helpers\SecurityLog;
use App\Http\Traits\ResolvesHamsProperty;
use App\Models\Location;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Room inspections of the signed-in user's property (TI2-30): pick a floor and a room,
 * then open the room's checklist. Staff and Property Admin only.
 */
class HamsInspectionController extends Controller
{
    use ResolvesHamsProperty;

    private const RECENTLY_OPENED_MINUTES = 30;

    private const HISTORY_PER_PAGE = 20;

    /**
     * The rooms still to inspect, one floor at a time, with the next room to walk to on top.
     */
    public function index(Request $request): View
    {
        $property = $this->propertyFor('inspect_rooms');
        $company = DB::table('companies')->where('id', $property)->first(['name', 'property_code', 'hams_inspection_interval_days', 'hams_staff_add_assets']);
        $floors = DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->whereNull('deleted_at')
            ->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']);
        $floor = $floors->firstWhere('id', $request->integer('floor'));
        if (! $floor && $request->filled('floor')) {
            $this->logIfAnotherProperty('locations', Location::class, $request->integer('floor'), $property);
        }
        $rooms = self::rooms($property, null, $company->hams_inspection_interval_days, true)->whereIn('parent_id', $floors->pluck('id'));
        // "Go to room" shows that room of the property on top, also when it is not due or out of service.
        $wanted = is_string($request->query('room')) ? mb_substr(trim($request->query('room')), 0, 20) : '';
        $found = $wanted === '' ? null : $rooms->firstWhere('hams_room_key', HamsLocationController::roomKey($wanted));
        // After an inspection: the next due room from where the inspector stands.
        $next = $found ?? self::nextRoom($rooms, $request->integer('after') ?: null, $floor?->id);
        $floor = $floors->firstWhere('id', $found->parent_id ?? $floor->id ?? $next->parent_id ?? null) ?? $floors->first();

        return view('hams.inspections.index', [
            'property' => $company,
            'floors' => $floors,
            'floor' => $floor,
            'dueByFloor' => $rooms->where('due', true)->countBy('parent_id'),
            'overdue' => $rooms->where('due', true)->whereNotNull('last_inspected_at')->count(),
            'rooms' => $floor ? $rooms->where('parent_id', $floor->id) : collect(),
            'next' => $next,
            'wanted' => $wanted,
            'found' => $found,
            'nothingToInspect' => $rooms->sum('asset_count') === 0,
            'numbersOnly' => $rooms->every(fn ($room) => ctype_digit($room->hams_room_number)),
        ]);
    }

    /**
     * The next room to inspect: the following due room on the same floor, else another one there, else the first due room
     * of the property (overdue before never inspected).
     *
     * @param  Collection<int, object>  $rooms  rooms() in walking order
     */
    private static function nextRoom(Collection $rooms, ?int $after, ?int $floor): ?object
    {
        $position = $after ? $rooms->values()->search(fn ($room) => $room->id === $after) : false;
        $floor ??= $position === false ? null : $rooms->values()[$position]->parent_id;
        $here = $rooms->values()->where('due', true)->where('parent_id', $floor);

        return ($position === false ? null : $here->first(fn ($room, $i) => $i > $position)) ?? $here->first() ?? self::dueFirst($rooms)->first();
    }

    /** How often rooms are inspected, and whether Staff may add what they find; Property Admin only. */
    public function updateInterval(Request $request): RedirectResponse
    {
        $this->propertyId(['property']);
        $property = $this->propertyFor('inspect_rooms');
        $validated = $request->validate(['interval' => ['required', 'integer', 'min:1', 'max:365'], 'staff_add_assets' => ['sometimes', 'boolean']]);
        DB::table('companies')->where('id', $property)->update(['hams_inspection_interval_days' => $validated['interval']]
            + (isset($validated['staff_add_assets']) ? ['hams_staff_add_assets' => (bool) $validated['staff_add_assets']] : []));

        return back()->with('success', trans('hams/inspections.interval_saved'));
    }

    public function open(int $room): RedirectResponse
    {
        $property = $this->propertyFor('inspect_rooms');

        return redirect()->route('hams.inspections.checklist', $this->newChecklist($property, $this->inspectableRoom($property, $room)->id));
    }

    /**
     * Inspect a room again to put a wrong inspection right. The answers come back filled in; the first inspection stays
     * in the room's past inspections. Only the room's latest one, by its inspector or the Property Admin.
     */
    public function correct(int $inspection): RedirectResponse
    {
        $property = $this->propertyFor('inspect_rooms');
        $found = $this->inspection($property, $inspection);
        abort_unless(self::canCorrect($found), 403);
        $results = DB::table('hams_inspection_results')->where('inspection_id', $found->id)->get(['asset_id', 'result', 'note']);

        return redirect()->route('hams.inspections.checklist', $this->newChecklist($property, $this->inspectableRoom($property, $found->room_id)->id, $found->id))
            ->withInput(['results' => $results->pluck('result', 'asset_id')->all(), 'notes' => $results->pluck('note', 'asset_id')->filter()->all()]);
    }

    private static function canCorrect(object $inspection): bool
    {
        return (auth()->id() === (int) $inspection->inspector_id || auth()->user()->hamsRole() === 'property')
            && ! DB::table('hams_inspections')->where('room_id', $inspection->room_id)->where('id', '>', $inspection->id)->exists();
    }

    private function inspection(int $property, int $id): object
    {
        $found = DB::table('hams_inspections')->where('id', $id)->where('company_id', $property)->first();
        if (! $found) {
            $this->logIfAnotherProperty('hams_inspections', 'hams_inspections', $id, $property);
            abort(404);
        }

        return $found;
    }

    public function checklist(int $checklist): View|RedirectResponse
    {
        $property = $this->propertyFor('inspect_rooms');
        $checklist = $this->ownChecklist($property, $checklist);
        $room = $this->room($checklist->room_id);
        if (DB::table('hams_inspections')->where('checklist_id', $checklist->id)->exists()) {
            // Submitted inspections are read-only.
            return redirect()->route('hams.inspections.index', ['floor' => $room->floor_id]);
        }
        // The room may have been set out of service or removed since the checklist was opened.
        $this->inspectableRoom($property, $checklist->room_id);

        $assets = $this->assetQuery($property)->whereIn('assets.id', json_decode($checklist->asset_ids, true))
            ->orderBy('categories.name')->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')->get();
        $lastInspection = DB::table('hams_inspections')->where('room_id', $checklist->room_id)->orderByDesc('id')->first(['id', 'inspector_name', 'submitted_at']);

        return view('hams.inspections.checklist', [
            'checklist' => $checklist,
            'draftKey' => self::draftKey($checklist->room_id),
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'room' => $room,
            // In the order one walks through a room; the same things in one place are told apart as "1 of 2".
            'areas' => self::numbered($assets)->groupBy('area')->sortKeysUsing(fn (string $a, string $b) => HamsRoomContents::areaOrder($a ?: null) <=> HamsRoomContents::areaOrder($b ?: null)),
            'photos' => json_decode((string) $checklist->photos, true) ?: [],
            'conditions' => self::latestConditions($property)->whereIn('r.asset_id', $assets->pluck('id'))->get()->keyBy('asset_id'),
            'reports' => HamsRepairs::reported($property, $assets->pluck('id')->all()),
            'canAdd' => self::canAddAssets($property),
            'correcting' => $checklist->corrects_id ? DB::table('hams_inspections')->where('id', $checklist->corrects_id)->first(['submitted_at']) : null,
            'inspectedToday' => ! $checklist->corrects_id && $lastInspection && HamsTime::local($lastInspection->submitted_at)->isSameDay(HamsTime::local(now())) ? $lastInspection : null,
            // Others who opened this room shortly before, so two people don't inspect it at once.
            'recentlyOpened' => DB::table('hams_room_checklists')->where('room_id', $checklist->room_id)
                ->where('opened_by', '!=', $checklist->opened_by)
                ->whereBetween('opened_at', [now()->parse($checklist->opened_at)->subMinutes(self::RECENTLY_OPENED_MINUTES), $checklist->opened_at])
                ->orderByDesc('opened_at')->get(['opened_by_name', 'opened_at'])->unique('opened_by_name'),
        ]);
    }

    /**
     * Gives assets in the same area with the same name a number: "Bedside lamp 1 of 2".
     *
     * @param  Collection<int, object>  $assets
     * @return Collection<int, object>
     */
    protected static function numbered(Collection $assets): Collection
    {
        foreach ($assets->groupBy(fn ($asset) => $asset->area.'|'.($asset->name ?: $asset->type)) as $same) {
            foreach ($same->values() as $i => $asset) {
                $name = $asset->name ?: $asset->type;
                $asset->label = $same->count() === 1 ? $name : trans('hams/inspections.numbered', ['name' => $name, 'number' => $i + 1, 'count' => $same->count()]);
            }
        }

        return $assets;
    }

    /** Whether the signed-in inspector may add an asset found in the room: on for Staff unless the Property Admin switched it off. */
    protected static function canAddAssets(int $property): bool
    {
        return auth()->user()->hamsCan('manage_assets') || DB::table('companies')->where('id', $property)->value('hams_staff_add_assets');
    }

    /** A photo of a problem, sent as soon as it is taken so a long inspection never loses it; a new one replaces it. */
    public function photo(Request $request, int $checklist, int $asset): JsonResponse
    {
        $property = $this->propertyFor('inspect_rooms');
        $checklist = $this->ownChecklist($property, $checklist);
        abort_unless(in_array($asset, json_decode($checklist->asset_ids, true), true), 404);
        abort_if(DB::table('hams_inspections')->where('checklist_id', $checklist->id)->exists(), 409);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.HamsAssetController::PHOTO_KB]],
            ['photo.*' => trans('hams/assets.photo_invalid')]);
        $name = HamsPhotos::saveProblem($property, $request->file('photo'));
        DB::transaction(function () use ($checklist, $asset, $name) {
            $photos = json_decode((string) DB::table('hams_room_checklists')->where('id', $checklist->id)->lockForUpdate()->value('photos'), true) ?: [];
            DB::table('hams_room_checklists')->where('id', $checklist->id)->update(['photos' => json_encode([$asset => $name] + $photos)]);
        });

        return response()->json(['url' => HamsPhotos::problemUrl($name)]);
    }

    /**
     * Saves every asset's result in one step, with the inspector and time taken from the server (TI2-31).
     */
    public function submit(Request $request, int $checklist): RedirectResponse
    {
        $property = $this->propertyFor('inspect_rooms');
        $checklist = $this->ownChecklist($property, $checklist);
        $room = $this->room($checklist->room_id);
        // A closure, because with() flashes to the session as soon as it is called.
        $submitted = fn () => redirect()->route('hams.inspections.index', ['floor' => $room->floor_id, 'after' => $checklist->room_id])
            ->with('success', trans('hams/inspections.submitted', ['room' => $room->hams_room_number]))
            ->with('clearDraft', self::draftKey($checklist->room_id));

        if (DB::table('hams_inspections')->where('checklist_id', $checklist->id)->exists()) {
            return $submitted();
        }
        $this->inspectableRoom($property, $checklist->room_id);

        $loaded = json_decode($checklist->asset_ids, true);
        if ($loaded === []) {
            return back()->withErrors(['results' => trans('hams/inspections.no_assets_hint')]);
        }

        $current = $this->roomAssets($property, $checklist->room_id)->pluck('id')->all();
        $added = array_values(array_diff($current, $loaded));
        $removed = array_values(array_diff($loaded, $current));
        if ($added || $removed) {
            $tags = fn (array $ids) => DB::table('assets')->whereIn('id', $ids)->orderBy('asset_tag')->pluck('asset_tag')->all();

            return redirect()->route('hams.inspections.checklist', $this->newChecklist($property, $checklist->room_id, $checklist->corrects_id))
                ->withInput()->with('roomChanged', ['added' => $tags($added), 'removed' => $tags($removed)]);
        }

        $validated = $request->validate(collect($loaded)->flatMap(fn ($id) => [
            "results.$id" => ['required', 'in:working,defective,missing'],
            "notes.$id" => ['nullable', 'string', 'max:1000'],
        ])->all(), [
            'results.*.required' => trans('hams/inspections.result_required'),
            'results.*.in' => trans('hams/inspections.result_required'),
        ]);

        $user = auth()->user();
        $assets = $this->assetQuery($property)->whereIn('assets.id', $loaded)->get()->keyBy('id');
        $defective = array_keys(array_filter($validated['results'], fn ($result) => $result === 'defective'));
        $inState = fn (array $states) => HamsRepairs::join($this->assetQuery($property), $property)->whereIn('assets.id', $defective)
            ->whereIn(DB::raw(HamsRepairs::state()), $states)->pluck('assets.id')->all();
        try {
            $photos = json_decode((string) $checklist->photos, true) ?: [];
            [$reported, $returned] = DB::transaction(function () use ($checklist, $property, $user, $loaded, $validated, $assets, $room, $photos, $inState) {
                // Two people may submit the same room at once: the second waits, and sees what the first saved.
                DB::table('locations')->where('id', $checklist->room_id)->lockForUpdate()->first(['id']);
                // Maintenance already knows of the ones waiting for repair or in repair.
                $known = $inState(['send', 'repair']);
                $now = now();
                $inspection = DB::table('hams_inspections')->insertGetId([
                    'company_id' => $property,
                    'room_id' => $checklist->room_id,
                    'checklist_id' => $checklist->id,
                    'inspector_id' => $user->id,
                    'inspector_name' => $user->display_name ?: $user->getFullNameAttribute(),
                    'inspector_role' => $user->hamsRole(),
                    'submitted_at' => $now,
                    'corrects_id' => $checklist->corrects_id,
                    'first_submitted_at' => $checklist->corrects_id
                        ? DB::table('hams_inspections')->where('id', $checklist->corrects_id)->value(DB::raw('COALESCE(first_submitted_at, submitted_at)')) : null,
                ]);
                DB::table('hams_inspection_results')->insert(array_map(fn ($id) => [
                    'inspection_id' => $inspection,
                    'company_id' => $property,
                    'asset_id' => $id,
                    'result' => $validated['results'][$id],
                    'note' => $validated['notes'][$id] ?? null,
                    'photo' => $validated['results'][$id] === 'working' ? null : ($photos[$id] ?? null),
                    'asset_tag' => $assets[$id]->asset_tag,
                    'model_name' => $assets[$id]->model,
                    'room_number' => $room->hams_room_number,
                    'floor_name' => $room->floor,
                    'created_at' => $now,
                ], $loaded));
                // A correction is about an earlier day, so it says nothing about a problem reported since.
                $returned = [];
                if (! $checklist->corrects_id) {
                    HamsRepairs::foundWorking($property, array_keys(array_filter($validated['results'], fn ($result) => $result === 'working')), $checklist->opened_at);
                    $returned = HamsRepairs::checkedByInspection($property, $validated['results'], $checklist->opened_at);
                }

                return [array_values(array_diff($inState(['send']), $known)), $returned];
            });
            HamsAlerts::reported($property, $reported);
            foreach ($returned as $asset) {
                HamsAlerts::reopened($property, $asset);
            }
        } catch (UniqueConstraintViolationException) {
            // A second submit of the same checklist raced this one; the first copy is kept.
        }

        return $submitted();
    }

    /**
     * A room's past inspections, newest first, with each one's result counts (TI2-32). Read-only.
     */
    public function history(Request $request, int $room): View
    {
        $property = $this->propertyFor('inspect_rooms');
        $found = DB::table('locations')->where('id', $room)->where('company_id', $property)->where('hams_type', 'room')->first(['hams_out_of_service', 'deleted_at']);
        if (! $found) {
            $this->logIfAnotherProperty('locations', Location::class, $room, $property);
            abort(404);
        }
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        $inspections = DB::table('hams_inspections as i')->where('i.room_id', $room)->where('i.company_id', $property)
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('i.submitted_at', '>=', HamsTime::startOfDay($from)))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('i.submitted_at', '<=', HamsTime::endOfDay($to)))
            ->leftJoin('hams_inspection_results as r', 'r.inspection_id', '=', 'i.id')
            ->groupBy('i.id', 'i.inspector_name', 'i.submitted_at', 'i.corrects_id')
            ->select(['i.id', 'i.inspector_name', 'i.submitted_at', 'i.corrects_id'])
            ->selectRaw("SUM(CASE WHEN r.result = 'working' THEN 1 ELSE 0 END) as working, SUM(CASE WHEN r.result = 'defective' THEN 1 ELSE 0 END) as defective, SUM(CASE WHEN r.result = 'missing' THEN 1 ELSE 0 END) as missing")
            ->orderByDesc('i.submitted_at')->orderByDesc('i.id')
            ->paginate(self::HISTORY_PER_PAGE)->withQueryString();

        return view('hams.inspections.history', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'room' => $this->room($room),
            'roomId' => $room,
            'canInspect' => ! $found->hams_out_of_service && ! $found->deleted_at,
            'inspections' => $inspections,
            'filters' => $filters,
        ]);
    }

    /**
     * One past inspection as recorded, each result next to the room's previous inspection (TI2-32). Read-only.
     */
    public function show(int $inspection): View
    {
        $property = $this->propertyFor('inspect_rooms');
        $inspection = $this->inspection($property, $inspection);

        $previous = DB::table('hams_inspections')->where('room_id', $inspection->room_id)->where('id', '<', $inspection->id)->max('id');
        $previousResults = DB::table('hams_inspection_results')->where('inspection_id', $previous)->pluck('result', 'asset_id');
        $now = DB::table('assets')->whereIn('assets.id', DB::table('hams_inspection_results')->where('inspection_id', $inspection->id)->select('asset_id'))
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')->where('room.hams_type', 'room'))
            ->get(['assets.id', 'assets.location_id', 'assets.deleted_at', 'status_labels.archived', 'room.hams_room_number'])->keyBy('id');

        $results = DB::table('hams_inspection_results')->where('inspection_id', $inspection->id)->get()
            ->each(function ($result) use ($previousResults, $now, $inspection) {
                $result->previous = $previousResults[$result->asset_id] ?? null;
                $result->changed = $result->previous !== null && $result->previous !== $result->result;
                $asset = $now[$result->asset_id] ?? null;
                // Shown next to the recorded result, which itself never changes.
                $result->now = match (true) {
                    ! $asset || $asset->deleted_at || $asset->archived => trans('hams/inspections.now_retired'),
                    (int) $asset->location_id !== (int) $inspection->room_id => $asset->hams_room_number
                        ? trans('hams/inspections.now_in_room', ['room' => $asset->hams_room_number]) : trans('hams/inspections.now_not_in_a_room'),
                    default => null,
                };
            })
            // New Defective or Missing first, then other changes, then the rest; by tag within each.
            ->sortBy([
                fn ($a, $b) => $this->changeRank($a) <=> $this->changeRank($b),
                fn ($a, $b) => [strlen($a->asset_tag), $a->asset_tag] <=> [strlen($b->asset_tag), $b->asset_tag],
            ])->values();

        // The floor as it was named when inspected; room numbers never change.
        $room = $this->room($inspection->room_id);
        if ($recorded = $results->first()) {
            $room->floor = $recorded->floor_name ?? $room->floor;
        }

        return view('hams.inspections.show', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'inspection' => $inspection,
            'room' => $room,
            'results' => $results,
            'hasPrevious' => $previous !== null,
            'canCorrect' => self::canCorrect($inspection),
            'correctedBy' => DB::table('hams_inspections')->where('corrects_id', $inspection->id)->orderByDesc('id')->first(['id', 'inspector_name', 'submitted_at']),
        ]);
    }

    private function changeRank(object $result): int
    {
        return match (true) {
            $result->changed && $result->result !== 'working' => 0,
            $result->changed => 1,
            default => 2,
        };
    }

    /**
     * Each asset's latest inspection result with its note, inspection, when it was submitted and by whom, for the property's assets.
     */
    public static function latestConditions(int $property): QueryBuilder
    {
        $p = DB::getTablePrefix();

        return DB::table('hams_inspection_results as r')->join('hams_inspections as i', 'i.id', '=', 'r.inspection_id')
            ->whereIn('r.id', DB::table('hams_inspection_results')->selectRaw('MAX(id)')->where('company_id', $property)->groupBy('asset_id'))
            // Repaired after that inspection: its Defective or Missing no longer counts.
            ->leftJoinSub(HamsRepairs::closed($property), 'closed', 'closed.asset_id', '=', 'r.asset_id')
            ->select(['r.asset_id', DB::raw("CASE WHEN {$p}r.result <> 'working' AND {$p}closed.closed_at >= COALESCE({$p}i.first_submitted_at, {$p}i.submitted_at) THEN 'repaired' ELSE {$p}r.result END as ".DB::getQueryGrammar()->wrap('condition')),
                'r.note as condition_note', 'r.photo as condition_photo', 'i.submitted_at as condition_at', DB::raw("COALESCE({$p}i.first_submitted_at, {$p}i.submitted_at) as condition_found_at"), 'i.inspector_name as condition_by', 'i.id as condition_inspection']);
    }

    /**
     * Where the phone keeps unsent answers: per user, because staff share phones.
     */
    private static function draftKey(int $room): string
    {
        return 'hams-inspection-user-'.auth()->id().'-room-'.$room;
    }

    private function newChecklist(int $property, int $room, ?int $corrects = null): int
    {
        $user = auth()->user();
        // The phone brings the answers of an unsent checklist back for a day, so its photos come along; a correction starts with the first ones.
        $photos = $corrects ? json_encode(DB::table('hams_inspection_results')->where('inspection_id', $corrects)->whereNotNull('photo')->pluck('photo', 'asset_id'))
            : DB::table('hams_room_checklists')->where('room_id', $room)->where('opened_by', $user->id)->where('opened_at', '>', now()->subDay())
                ->whereNotIn('id', DB::table('hams_inspections')->where('room_id', $room)->select('checklist_id'))->orderByDesc('id')->value('photos');

        return DB::table('hams_room_checklists')->insertGetId([
            'photos' => $photos,
            'company_id' => $property,
            'room_id' => $room,
            'opened_by' => $user->id,
            'opened_by_name' => $user->display_name ?: $user->getFullNameAttribute(),
            // TI2-33: History shows the role the person had when they opened the checklist.
            'opened_by_role' => $user->hamsRole(),
            'asset_ids' => json_encode($this->roomAssets($property, $room)->pluck('id')),
            'opened_at' => now(),
            'corrects_id' => $corrects,
        ]);
    }

    /**
     * A checklist of the user's property that the user opened; anything else is "not found".
     */
    protected function ownChecklist(int $property, int $checklist): object
    {
        $found = DB::table('hams_room_checklists')->where('id', $checklist)->where('company_id', $property)
            ->where('opened_by', auth()->id())->first();
        if (! $found) {
            $this->logIfAnotherProperty('hams_room_checklists', 'hams_room_checklists', $checklist, $property);
            abort(404);
        }

        return $found;
    }

    protected function room(int $room): object
    {
        return DB::table('locations as room')->join('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->leftJoin('hams_room_classes as class', 'class.id', '=', 'room.hams_room_class_id')
            ->where('room.id', $room)->first(['room.id', 'room.hams_room_number', 'room.hams_room_class_id', 'room.name', 'floor.id as floor_id', 'floor.name as floor', 'class.name as class']);
    }

    /**
     * The due rooms of a rooms() list, for the dashboard and "all due rooms": overdue first, then never inspected,
     * each in the list's own order (floor, then room number).
     */
    public static function dueFirst(Collection $rooms): Collection
    {
        return $rooms->where('due', true)->sortBy(fn ($room) => $room->last_inspected_at === null)->values()
            ->each(fn ($room) => $room->floor = $room->floor_name);
    }

    /**
     * Rooms that can be inspected (of one floor, or the whole property) by floor and room number, with when each was last
     * inspected, how many assets it has and whether it is due. A room without assets has nothing to inspect, so it is never
     * due; out-of-service rooms, also never due, are left out unless asked for.
     */
    public static function rooms(int $property, ?int $floor, int $intervalDays, bool $withOutOfService = false): Collection
    {
        $rooms = DB::table('locations as room')->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->where('room.company_id', $property)->when($floor, fn ($query) => $query->where('room.parent_id', $floor))->where('room.hams_type', 'room')
            ->whereNull('room.deleted_at')->when(! $withOutOfService, fn ($query) => $query->where('room.hams_out_of_service', false))
            ->orderBy('floor.hams_sort_order')->orderBy('floor.name')->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->get(['room.id', 'room.parent_id', 'room.hams_room_number', 'room.hams_room_key', 'room.name', 'room.hams_out_of_service', 'floor.name as floor_name']);
        $lastInspected = DB::table('hams_inspections')->whereIn('room_id', $rooms->pluck('id'))->groupBy('room_id')
            ->selectRaw('room_id, max(submitted_at) as last_inspected')->pluck('last_inspected', 'room_id');
        // Assets now in each room; retired ones are no longer inspected.
        $assets = DB::table('assets')->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->where(fn ($query) => $query->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0))
            ->where('assets.company_id', $property)->whereNull('assets.deleted_at')->whereIn('assets.location_id', $rooms->pluck('id'));
        $assetCounts = (clone $assets)->groupBy('assets.location_id')->selectRaw('assets.location_id, count(*) as total')->pluck('total', 'location_id');
        // Those whose latest result is Defective or Missing.
        $problems = $assets->joinSub(self::latestConditions($property), 'latest', 'latest.asset_id', '=', 'assets.id')
            ->whereIn('latest.condition', ['defective', 'missing'])
            ->groupBy('assets.location_id', 'latest.condition')
            ->selectRaw('assets.location_id, latest.condition, count(*) as total')->get()->groupBy('location_id');

        return $rooms->each(function ($room) use ($intervalDays, $lastInspected, $assetCounts, $problems) {
            $last = $lastInspected[$room->id] ?? null;
            $room->last_inspected_at = $last ? now()->parse($last) : null;
            $room->asset_count = (int) ($assetCounts[$room->id] ?? 0);
            $room->due = $room->asset_count > 0 && ! $room->hams_out_of_service
                && (! $last || $room->last_inspected_at->lte(now()->subDays($intervalDays)));
            $room->days_overdue = $room->due && $last ? (int) $room->last_inspected_at->copy()->addDays($intervalDays)->diffInDays(now()) : 0;
            $room->problems = collect($problems[$room->id] ?? [])->pluck('total', 'condition')->map(fn ($total) => (int) $total)->all();
        });
    }

    protected function inspectableRoom(int $property, int $room): object
    {
        $found = DB::table('locations')->where('id', $room)->where('company_id', $property)->where('hams_type', 'room')
            ->whereNull('deleted_at')->where('hams_out_of_service', false)->first(['id']);
        if (! $found) {
            $this->logIfAnotherProperty('locations', Location::class, $room, $property);
            abort(404);
        }

        return $found;
    }

    /**
     * Writes a security log line when the requested row belongs to another property; the caller still answers "not found".
     */
    protected function logIfAnotherProperty(string $table, string $model, int $id, int $property): void
    {
        if (DB::table($table)->where('id', $id)->where('company_id', '!=', $property)->exists()) {
            SecurityLog::blockedCrossPropertyRequest(request(), $model, [$id]);
        }
    }

    /**
     * Active assets of a room in a fixed order: by type, then tag (shorter tags first), then id.
     */
    private function roomAssets(int $property, int $room): Collection
    {
        return $this->assetQuery($property)->where('assets.location_id', $room)
            ->orderBy('categories.name')->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')->orderBy('assets.id')
            ->get();
    }

    public static function assetQuery(int $property): QueryBuilder
    {
        $prefix = DB::getTablePrefix();

        return DB::table('assets')->where('assets.company_id', $property)->whereNull('assets.deleted_at')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            // Retired assets are not inspected.
            ->where(fn ($query) => $query->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0))
            ->select(['assets.id', 'assets.asset_tag', 'assets.name', 'assets.hams_old_label', 'models.name as model', 'categories.name as type', 'categories.id as type_id',
                'status_labels.deployable', 'status_labels.pending', DB::raw("COALESCE({$prefix}assets.hams_area, {$prefix}categories.hams_area, '') as area")]);
    }
}
