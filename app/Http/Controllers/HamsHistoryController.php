<?php

namespace App\Http\Controllers;

use App\Enums\ActionType;
use App\Helpers\HamsTime;
use App\Helpers\SecurityLog;
use App\Models\Asset;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * HAMS "who did what" history (FR-10): one read-only list over every HAMS history table, scoped by role and property.
 * There is no route that changes an entry, and the history tables refuse edits and deletes in the database.
 */
class HamsHistoryController extends Controller
{
    /** HAMS account actions, kept in Snipe-IT's action_logs. */
    private const ACCOUNT_ACTIONS = [ActionType::Invited, ActionType::PermissionsChanged, ActionType::RoleChanged, ActionType::DepartmentChanged, ActionType::AccessRevoked, ActionType::AccessRestored];

    private const COLUMNS = ['source', 'entry_id', 'company_id', 'actor_id', 'actor_name', 'role', 'action', 'record', 'record_note',
        'asset_id', 'room_id', 'floor_id', 'changes', 'old_value', 'new_value', 'summary', 'reason', 'created_at'];

    public function index(Request $request): View
    {
        $role = (string) $request->user()->hamsRole();
        abort_unless(in_array($role, ['system', 'property', 'staff', 'maintenance'], true), 403);
        // Maintenance Personnel with room inspections as extra work (TI2-178) see what Staff see.
        if ($role === 'maintenance' && $request->user()->hasHamsAccess(['staff'])) {
            $role = 'staff';
        }
        $property = $role === 'system' ? null : $this->property($request->user());

        $filters = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date',
            'floor' => 'nullable|integer', 'room' => 'nullable|integer', 'asset' => 'nullable|integer',
            'person' => 'nullable|integer', 'action' => 'nullable|string|max:60',
        ]);

        if ($property !== null) {
            $this->logOtherPropertyFilters($request, $property, $filters);
        }
        $visible = $this->visible($role, $property);
        $entries = $visible ? $this->filtered(clone $visible, $filters)->orderByDesc('created_at')->orderByDesc('entry_id')
            ->paginate(25)->withQueryString() : null;

        return view('hams.history.index', [
            'role' => $role,
            'property' => $property ? DB::table('companies')->where('id', $property)->first(['id', 'name']) : null,
            'filters' => $filters,
            'filtering' => array_filter($filters, fn ($value) => $value !== null && $value !== '') !== [],
            'entries' => $entries,
            'rows' => $entries ? $this->present(collect($entries->items())) : collect(),
            'options' => $this->options($role, $property, $visible),
            'zone' => HamsTime::ZONE_NAME,
        ]);
    }

    /**
     * The property of a Property Admin, Staff or Maintenance account: exactly one, or no history at all.
     */
    private function property(User $user): int
    {
        $ids = $user->companies()->pluck('companies.id');
        abort_unless($ids->count() === 1, 403);

        return (int) $ids->first();
    }

    /**
     * A filter naming another property's floor, room, asset or person is written to the security log (NFR-02). The page
     * still just shows nothing, so the answer never confirms the record exists.
     *
     * @param  array<string, mixed>  $filters
     */
    private function logOtherPropertyFilters(Request $request, int $property, array $filters): void
    {
        $elsewhere = fn (string $table, mixed $id) => $id !== null
            && DB::table($table)->where('id', (int) $id)->whereNotNull('company_id')->where('company_id', '!=', $property)->exists();

        foreach (['floor', 'room'] as $place) {
            if ($elsewhere('locations', $filters[$place] ?? null)) {
                SecurityLog::blockedCrossPropertyRequest($request, Location::class, [(int) $filters[$place]]);
            }
        }
        if ($elsewhere('assets', $filters['asset'] ?? null)) {
            SecurityLog::blockedCrossPropertyRequest($request, Asset::class, [(int) $filters['asset']]);
        }
        $person = $filters['person'] ?? null;
        if ($person !== null && DB::table('company_user')->where('user_id', (int) $person)->where('company_id', '!=', $property)->exists()
            && ! DB::table('company_user')->where('user_id', (int) $person)->where('company_id', $property)->exists()) {
            SecurityLog::blockedCrossPropertyRequest($request, User::class, [(int) $person]);
        }
    }

    /**
     * Every entry the role may see, as one query. Super Admin: technical entries only (property setup and accounts).
     * Property Admin: their property's assets, floors and rooms, and accounts. Staff: assets, floors and rooms.
     * Maintenance Personnel: problems reported and repairs only.
     */
    private function visible(string $role, ?int $property): ?Builder
    {
        $sources = match ($role) {
            'system' => [$this->propertySetup(), $this->accounts(), $this->roleRights()],
            'property' => [$this->assets(), $this->locations(), $this->checklists(), $this->inspections(), $this->accounts()],
            'staff' => [$this->assets(), $this->locations(), $this->checklists(), $this->inspections()],
            'maintenance' => [$this->assets()->whereIn('h.action', ['problem_reported', 'sent_for_repair', 'repair_started', 'repair_fixed', 'repair_reopened', 'back_in_use'])],
            default => [],
        };
        if ($sources === []) {
            return null;
        }
        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }
        $query = DB::query()->fromSub($union, 'entries');

        // Entries without a property stay with the Super Admin.
        return $property === null ? $query : $query->where('company_id', $property);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filtered(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', HamsTime::startOfDay($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', HamsTime::endOfDay($to)))
            // Numbers, not text: SQLite compares the union's untyped columns strictly.
            ->when($filters['floor'] ?? null, fn ($q, $id) => $q->where('floor_id', (int) $id))
            ->when($filters['room'] ?? null, fn ($q, $id) => $q->where('room_id', (int) $id))
            // An asset's history includes the inspections that checked it.
            ->when($filters['asset'] ?? null, fn ($q, $id) => $q->where(fn ($q) => $q->where('asset_id', (int) $id)
                ->orWhere(fn ($q) => $q->where('source', 'inspection')->whereIn('entry_id',
                    DB::table('hams_inspection_results')->where('asset_id', $id)->select('inspection_id')))))
            ->when($filters['person'] ?? null, fn ($q, $id) => $q->where('actor_id', (int) $id))
            // Opening a checklist changes nothing: listed only when that action is asked for.
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', $action), fn ($q) => $q->where('source', '!=', 'checklist'));
    }

    /**
     * @param  array<string, mixed>  $columns  Expressions for the shared columns; the rest are null.
     */
    private function source(Builder $query, array $columns): Builder
    {
        return $query->select(array_map(
            fn (string $column) => DB::raw(($columns[$column] ?? 'NULL').' as '.$column),
            self::COLUMNS,
        ));
    }

    private function assets(): Builder
    {
        return $this->source(DB::table('hams_asset_history as h')
            ->leftJoin('assets as a', 'a.id', '=', 'h.asset_id')
            ->leftJoin('locations as r', 'r.id', '=', 'a.location_id'), [
                'source' => "'asset'", 'entry_id' => 'h.id', 'company_id' => 'h.company_id', 'actor_id' => 'h.actor_id',
                'actor_name' => 'h.actor_name', 'role' => 'h.role', 'action' => 'h.action', 'record' => 'a.asset_tag',
                'record_note' => 'a.name', 'asset_id' => 'h.asset_id', 'room_id' => 'a.location_id', 'floor_id' => 'r.parent_id',
                'changes' => 'h.changes', 'summary' => 'h.summary', 'reason' => 'h.reason', 'created_at' => 'h.created_at',
            ]);
    }

    private function locations(): Builder
    {
        return $this->source(DB::table('hams_location_history as h')->leftJoin('locations as l', 'l.id', '=', 'h.location_id'), [
            'source' => "'location'", 'entry_id' => 'h.id', 'company_id' => 'h.company_id', 'actor_id' => 'h.actor_id',
            'actor_name' => 'h.actor_name', 'role' => 'h.role', 'action' => 'h.action', 'record' => 'l.name',
            'record_note' => 'l.hams_room_number',
            'room_id' => "CASE WHEN l.hams_type = 'room' THEN l.id END",
            'floor_id' => "CASE WHEN l.hams_type = 'room' THEN l.parent_id ELSE l.id END",
            'old_value' => 'h.old_value', 'new_value' => 'h.new_value', 'created_at' => 'h.created_at',
        ]);
    }

    private function propertySetup(): Builder
    {
        return $this->source(DB::table('hams_property_history as h')->leftJoin('companies as c', 'c.id', '=', 'h.company_id'), [
            'source' => "'property'", 'entry_id' => 'h.id', 'company_id' => 'h.company_id', 'actor_id' => 'h.actor_id',
            'actor_name' => 'h.actor_name', 'role' => 'h.role', 'action' => 'h.action', 'record' => 'c.name',
            'old_value' => 'h.old_value', 'new_value' => 'h.new_value', 'reason' => 'h.reason', 'created_at' => 'h.created_at',
        ]);
    }

    private function checklists(): Builder
    {
        return $this->source(DB::table('hams_room_checklists as h')->leftJoin('locations as r', 'r.id', '=', 'h.room_id'), [
            'source' => "'checklist'", 'entry_id' => 'h.id', 'company_id' => 'h.company_id', 'actor_id' => 'h.opened_by',
            'actor_name' => 'h.opened_by_name', 'action' => "'checklist opened'", 'record' => 'r.name',
            // Saved since TI2-33; older checklists take the role from the inspection the same person submitted for them.
            'role' => 'COALESCE(h.opened_by_role, (SELECT MIN(i.inspector_role) FROM '.DB::getTablePrefix().'hams_inspections i WHERE i.checklist_id = h.id AND i.inspector_id = h.opened_by))',
            'record_note' => 'r.hams_room_number', 'room_id' => 'h.room_id', 'floor_id' => 'r.parent_id', 'created_at' => 'h.opened_at',
        ]);
    }

    private function inspections(): Builder
    {
        return $this->source(DB::table('hams_inspections as h')->leftJoin('locations as r', 'r.id', '=', 'h.room_id'), [
            'source' => "'inspection'", 'entry_id' => 'h.id', 'company_id' => 'h.company_id', 'actor_id' => 'h.inspector_id',
            'actor_name' => 'h.inspector_name', 'role' => 'h.inspector_role', 'action' => "'inspection submitted'", 'record' => 'r.name',
            'record_note' => 'r.hams_room_number', 'room_id' => 'h.room_id', 'floor_id' => 'r.parent_id', 'created_at' => 'h.submitted_at',
        ]);
    }

    private function accounts(): Builder
    {
        $types = array_map(fn (ActionType $type) => DB::getPdo()->quote($type->value), self::ACCOUNT_ACTIONS);

        return $this->source(DB::table('action_logs as h')->leftJoin('users as u', 'u.id', '=', 'h.item_id')
            ->where('h.item_type', User::class)->whereNull('h.deleted_at')
            ->whereRaw('h.action_type in ('.implode(',', $types).')'), [
                'source' => "'account'", 'entry_id' => 'h.id', 'company_id' => 'h.company_id', 'actor_id' => 'h.created_by',
                'role' => 'h.hams_role', 'action' => 'h.action_type', 'record' => 'u.first_name', 'record_note' => 'u.last_name',
                'changes' => 'h.log_meta', 'reason' => 'h.note', 'created_at' => 'h.created_at',
            ]);
    }

    /**
     * Changes to what a role can do (TI2-179). They reach every property, so only the Super Admin sees them.
     */
    private function roleRights(): Builder
    {
        return $this->source(DB::table('action_logs as h')->leftJoin('permission_groups as g', 'g.id', '=', 'h.item_id')
            ->where('h.item_type', Group::class)->whereNull('h.deleted_at')
            ->where('h.action_type', ActionType::RoleRightsChanged->value), [
                'source' => "'account'", 'entry_id' => 'h.id', 'company_id' => 'h.company_id', 'actor_id' => 'h.created_by',
                'role' => 'h.hams_role', 'action' => 'h.action_type', 'record' => 'g.name',
                'changes' => 'h.log_meta', 'reason' => 'h.note', 'created_at' => 'h.created_at',
            ]);
    }

    /**
     * Entries in plain words: names instead of ids, "System" for automatic actions, revoked people marked.
     *
     * @param  Collection<int, object>  $entries
     */
    private function present(Collection $entries): Collection
    {
        $userIds = $entries->pluck('actor_id')->merge($entries->flatMap(fn ($entry) => [
            json_decode((string) $entry->old_value)->user_id ?? null, json_decode((string) $entry->new_value)->user_id ?? null,
        ]))->filter()->unique();
        $people = DB::table('users')->whereIn('id', $userIds)->get(['id', 'first_name', 'last_name', 'username', 'activated'])->keyBy('id');
        $results = DB::table('hams_inspection_results')
            ->whereIn('inspection_id', $entries->where('source', 'inspection')->pluck('entry_id'))->orderBy('id')->get()->groupBy('inspection_id');

        return $entries->map(fn (object $entry) => [
            'id' => $entry->source.'-'.$entry->entry_id,
            'person' => $entry->actor_id ? $this->person($people->get($entry->actor_id), $entry->actor_name) : trans('hams.history.system'),
            // Inspections keep the role key (staff), the other tables keep its label (Staff).
            'role' => $entry->role ? (string) (trans()->has('general.hams_roles.'.$entry->role) ? trans('general.hams_roles.'.$entry->role) : $entry->role)
                : trans('hams.history.role_not_recorded'),
            'action' => $this->actionLabel($entry->source, (string) $entry->action),
            'record' => $this->record($entry),
            'date' => HamsTime::date($entry->created_at),
            'time' => HamsTime::time($entry->created_at),
            'is_asset' => $entry->source === 'asset',
            // A summary that only repeats the record (the tag of a new asset) adds nothing.
            'summary' => $entry->summary === $entry->record ? null : $entry->summary,
            'reason' => $entry->reason,
            'changes' => $entry->source === 'inspection'
                ? $results->get($entry->entry_id, collect())->map(fn ($result) => [
                    trim($result->asset_tag.' · '.$result->model_name, ' ·'), '—',
                    trim(trans('hams/inspections.results.'.$result->result).($result->note ? ' — '.$result->note : '')),
                ])->all()
                : $this->changes($entry, $people),
        ]);
    }

    private function person(?object $user, ?string $storedName): string
    {
        $name = $user ? (trim($user->first_name.' '.$user->last_name) ?: $user->username) : ($storedName ?: trans('hams.history.unknown_person'));

        return $user && ! $user->activated ? $name.' '.trans('hams.history.access_revoked') : $name;
    }

    private function actionLabel(string $source, string $action): string
    {
        // Entries from before "room class" was called "room type" on the screens keep their stored action.
        if ($source === 'location' && $action === 'Room class changed') {
            return trans('hams/locations.type_changed');
        }

        return $source === 'account' ? trans('general.'.str_replace(' ', '_', $action)) : ucfirst(str_replace('_', ' ', $action));
    }

    private function record(object $entry): string
    {
        return match ($entry->source) {
            'asset' => trim($entry->record.' · '.$entry->record_note, ' ·'),
            'location', 'checklist', 'inspection' => match (true) {
                (bool) $entry->record_note => trans('hams.history.room', ['number' => $entry->record_note]),
                // Floors are named by number ("3"), so say what the number is.
                $entry->source === 'location' && $entry->room_id === null && ctype_digit((string) $entry->record) => trans('hams.history.floor_record', ['number' => $entry->record]),
                default => (string) $entry->record,
            },
            'account' => trim($entry->record.' '.$entry->record_note),
            default => (string) $entry->record,
        } ?: trans('hams.history.unknown_record');
    }

    /**
     * What changed, as [field, old, new] in plain words.
     *
     * @param  Collection<int, object>  $people
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function changes(object $entry, Collection $people): array
    {
        $rows = [];
        // Asset and account entries keep {"Field": {"old": ..., "new": ...}}; "meta" holds ids for undoing, not for people.
        foreach ((array) json_decode((string) $entry->changes, true) as $field => $change) {
            if ($field !== 'meta' && is_array($change) && array_key_exists('new', $change)) {
                $field = $entry->source === 'account' ? trans(in_array($field, ['role', 'department', 'extra_work'], true) ? 'hams.'.$field : 'hams.permissions_title') : (string) $field;
                $rows[] = [$field, $this->plain($change['old'] ?? null), $this->plain($change['new'])];
            }
        }
        // Floor, room and property entries keep the old and new record.
        $old = (array) json_decode((string) $entry->old_value, true);
        $new = (array) json_decode((string) $entry->new_value, true);
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            if ($key === 'user_id') {
                // The person the entry is about, even when it is the same before and after (a revoke).
                $rows[] = [trans('hams.history.person'), $this->personName($people, $old[$key] ?? null), $this->personName($people, $new[$key] ?? null)];

                continue;
            }
            if (($old[$key] ?? null) === ($new[$key] ?? null)) {
                continue;
            }
            [$field, $words] = $this->field((string) $key);
            $rows[] = [$field, $words($old[$key] ?? null), $words($new[$key] ?? null)];
        }

        return $rows;
    }

    /**
     * The label of a stored field and how to say its values, for the codes and flags the HAMS tables keep.
     *
     * @return array{0: string, 1: callable(mixed): string}
     */
    private function field(string $key): array
    {
        $flag = fn (string $yes, string $no) => fn ($value) => $value === null ? '—' : trans($value ? $yes : $no);

        return match ($key) {
            'type' => [trans('hams/locations.room_type'), fn ($value) => $value ? trans('hams/locations.types.'.$value) : '—'],
            'class' => [trans('hams/room-classes.room_class'), fn ($value) => $this->plain($value)],
            'out_of_service' => [trans('hams/locations.status'), $flag('hams/locations.out_of_service', 'hams/locations.in_service')],
            'property_active' => [trans('hams.status'), $flag('hams.history.property_on', 'hams.history.property_off')],
            'active' => [trans('hams.history.access'), $flag('hams.statuses.active', 'hams.statuses.revoked')],
            'sort_order' => [trans('hams/locations.display_order'), fn ($value) => $this->plain($value)],
            default => [ucfirst(str_replace('_', ' ', $key)), fn ($value) => $this->plain($value)],
        };
    }

    private function personName(Collection $people, mixed $id): string
    {
        return $id ? $this->person($people->get($id), null) : '—';
    }

    private function plain(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => trans($value ? 'general.yes' : 'general.no'),
            is_array($value) => implode(', ', array_map(fn ($item) => $this->plain($item), $value)),
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 => HamsTime::day($value),
            default => (string) $value,
        };
    }

    /**
     * Filter choices from the property's own floors, rooms, assets and the people who appear in its history.
     *
     * @return array<string, Collection<int|string, string>>
     */
    private function options(string $role, ?int $property, ?Builder $visible): array
    {
        $hotel = $property !== null && $role !== 'maintenance';
        $places = $hotel ? DB::table('locations')->where('company_id', $property)->whereNotNull('hams_type')
            ->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name', 'hams_type', 'hams_room_number']) : collect();
        $people = $visible ? DB::table('users')->whereIn('id', (clone $visible)->whereNotNull('actor_id')->distinct()->pluck('actor_id'))
            ->get(['id', 'first_name', 'last_name', 'username', 'activated']) : collect();

        return [
            'floors' => $places->where('hams_type', 'floor')->pluck('name', 'id'),
            'rooms' => $places->where('hams_type', 'room')->mapWithKeys(fn ($room) => [$room->id => $room->hams_room_number ?: $room->name])
                ->sort(SORT_NATURAL | SORT_FLAG_CASE),
            'assets' => $hotel ? DB::table('assets')->where('company_id', $property)->orderBy('asset_tag')->pluck('asset_tag', 'id') : collect(),
            'people' => $people->mapWithKeys(fn ($user) => [$user->id => $this->person($user, null)])->sort(),
            'actions' => $visible ? (clone $visible)->distinct()->orderBy('action')->get(['source', 'action'])
                ->mapWithKeys(fn ($entry) => [$entry->action => $this->actionLabel($entry->source, $entry->action)]) : collect(),
        ];
    }
}
