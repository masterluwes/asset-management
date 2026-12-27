<?php

namespace App\Http\Controllers;

use App\Helpers\HamsCatalog;
use App\Helpers\HamsRoomTypes;
use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Room types of the signed-in Property Admin's property (TI2-183), such as Standard or Executive, and what each holds:
 * models and quantities per area. Every room of a type can then be registered at once from the asset registry.
 * People read "room type"; the code, tables and addresses keep the first name, room class. A room's kind of space
 * (guest room, public area, back of house) is locations.hams_room_type.
 */
class HamsRoomClassController extends Controller
{
    use ResolvesHamsProperty;

    /** Most of one model an area of a room class may hold. */
    public const MAX_QUANTITY = 20;

    public function index(): View
    {
        $property = $this->propertyFor('manage_rooms');
        $classes = self::classes($property)->orderBy('name')->get(['id', 'name']);

        return view('hams.locations.classes', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'classes' => $classes,
            'items' => self::items($classes->pluck('id')->all())->groupBy('room_class_id'),
            'roomCounts' => DB::table('locations')->where('company_id', $property)->where('hams_type', 'room')->whereNull('deleted_at')
                ->whereNotNull('hams_room_class_id')->groupBy('hams_room_class_id')->pluck(DB::raw('count(*)'), 'hams_room_class_id'),
            'choices' => self::choices($property),
            'usual' => self::usualChoices(),
            ...HamsAssetController::modelChoices($property),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $name = $this->validName($request, $property);
        $copy = $request->validate(self::copyRules($property), self::messages());
        $id = DB::transaction(fn () => self::create($property, $name, 'name',
            self::contents($property, $copy['new_type_copy'] ?? null, $request->boolean('new_type_kitchen'))));

        // Straight on to what it holds.
        return to_route('hams.locations.classes.edit', $id)->with('success', trans('hams/room-classes.created', ['name' => $name]));
    }

    /** Adds the usual classes the property does not have yet, with their usual contents. */
    public function starter(): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $added = DB::transaction(fn () => self::addUsual($property));

        return back()->with('success', trim(trans_choice('hams/room-classes.starter_added', count($added), ['count' => count($added)])
            .' '.self::leftOut($added)));
    }

    /** Copies contents into a class that holds nothing yet; a list the property made itself is never replaced. */
    public function fill(Request $request, int $roomClass): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $class = $this->roomClass($property, $roomClass);
        $copy = $request->validate(['new_type_copy' => ['required', ...array_slice(self::copyRules($property)['new_type_copy'], 1)]], self::messages())['new_type_copy'];
        $rows = self::contents($property, $copy);
        DB::transaction(function () use ($class, $rows) {
            DB::table('hams_room_classes')->where('id', $class->id)->lockForUpdate()->value('id');
            if (DB::table('hams_room_class_items')->where('room_class_id', $class->id)->exists()) {
                throw ValidationException::withMessages(['class' => trans('hams/room-classes.not_empty', ['name' => $class->name])]);
            }
            self::insertItems($class->id, $rows);
        });

        return back()->with('success', trim(trans('hams/room-classes.filled', ['name' => $class->name,
            'assets' => trans_choice('hams/room-classes.asset_count', $rows->sum('quantity'), ['count' => $rows->sum('quantity')])])
            .' '.self::leftOut(str_starts_with($copy, self::USUAL) ? [substr($copy, strlen(self::USUAL))] : [])));
    }

    public function update(Request $request, int $roomClass): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $this->roomClass($property, $roomClass);
        // Its own error bag, so a taken name shows beside this class's rename field and not on the Add field.
        $name = $this->validName($request, $property, $roomClass, 'rename');
        DB::table('hams_room_classes')->where('id', $roomClass)->update(['name' => $name, 'updated_at' => now()]);

        return back()->with('success', trans('hams/room-classes.saved', ['name' => $name]));
    }

    /** Removes a class no room uses, with its list of models. */
    public function destroy(int $roomClass): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $class = $this->roomClass($property, $roomClass);
        DB::transaction(function () use ($property, $class) {
            if (DB::table('locations')->where('company_id', $property)->where('hams_type', 'room')->whereNull('deleted_at')
                ->where('hams_room_class_id', $class->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['class' => trans('hams/room-classes.in_use', ['name' => $class->name])]);
            }
            DB::table('hams_room_class_items')->where('room_class_id', $class->id)->delete();
            DB::table('hams_room_classes')->where('id', $class->id)->delete();
        });

        return back()->with('success', trans('hams/room-classes.removed', ['name' => $class->name]));
    }

    /** Sets how many of a model an area of the class holds; 0 takes the model off that area's list. */
    public function setItem(Request $request, int $roomClass): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $class = $this->roomClass($property, $roomClass);
        $data = $request->validate([
            'model_id' => HamsAssetController::modelRule($property),
            'quantity' => ['required', 'integer', 'between:0,'.self::MAX_QUANTITY],
            'area' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
        ], [
            'area.*' => trans('hams/room-classes.area_invalid'),
            'model_id.*' => trans('hams/assets.model_invalid'),
            'quantity.*' => trans('hams/room-classes.quantity_invalid', ['max' => self::MAX_QUANTITY]),
        ]);
        $model = DB::table('models')->where('id', $data['model_id'])->value('name');
        $usual = DB::table('models')->join('categories', 'categories.id', '=', 'models.category_id')->where('models.id', $data['model_id'])->value('categories.hams_area');
        $area = ($data['area'] ?? null) ?: $usual;
        // A row without an area is in the usual one of its type.
        $item = DB::table('hams_room_class_items')->where('room_class_id', $roomClass)->where('model_id', $data['model_id'])
            ->where(fn ($query) => $query->where('hams_area', $area)->when($area === $usual, fn ($query) => $query->orWhereNull('hams_area')));
        if ((int) $data['quantity'] === 0) {
            $item->delete();

            return back()->with('success', trans('hams/room-classes.item_removed', ['model' => $model, 'name' => $class->name]));
        }
        if ($id = $item->value('id')) {
            DB::table('hams_room_class_items')->where('id', $id)->update(['quantity' => $data['quantity'], 'hams_area' => $area, 'updated_at' => now()]);
        } else {
            // Two people adding the same model at once end with the last one's quantity.
            DB::table('hams_room_class_items')->upsert(['room_class_id' => $roomClass, 'model_id' => $data['model_id'], 'hams_area' => $area,
                'quantity' => $data['quantity'], 'created_at' => now(), 'updated_at' => now()], ['room_class_id', 'model_id', 'hams_area'], ['quantity', 'updated_at']);
        }

        return back()->with('success', trans('hams/room-classes.item_saved', ['count' => $data['quantity'], 'model' => $model, 'name' => $class->name]));
    }

    /** The page that sets what a room type holds: every asset type by area, ticked with how many. */
    public function edit(int $roomClass): View
    {
        $property = $this->propertyFor('manage_rooms');
        $class = $this->roomClass($property, $roomClass);
        $held = self::items([$class->id])->groupBy(fn (object $item) => $item->type_id.'|'.$item->area);
        $models = HamsCatalog::models($property)->orderBy('models.name')->get(['models.id', 'models.name', 'models.category_id as type_id',
            'categories.name as type', 'categories.hams_area as area', 'categories.hams_company_id as own'])->groupBy('type_id');
        // One row per type in its usual area, plus one for each other area or second model it is held with.
        $rows = $models->map(fn (Collection $choices) => (object) ['type' => $choices[0]->type, 'area' => $choices[0]->area, 'own' => (bool) $choices[0]->own,
            'type_id' => $choices[0]->type_id, 'models' => $choices, 'model_id' => (HamsRoomTypes::usualModel($choices) ?? $choices[0])->id, 'quantity' => 0]);
        $all = $rows->flatMap(function (object $row) use ($held) {
            $usual = $held->get($row->type_id.'|'.$row->area, collect());
            $elsewhere = $held->only($held->keys()->filter(fn (string $key) => str_starts_with($key, $row->type_id.'|') && $key !== $row->type_id.'|'.$row->area)->all())->collapse();
            $holding = $usual->concat($elsewhere)->map(fn (object $item) => (object) ['model_id' => $item->model_id, 'area' => $item->area, 'quantity' => (int) $item->quantity])
                ->map(fn (object $item) => (object) ((array) $item + (array) $row));

            return $usual->isEmpty() ? collect([$row])->concat($holding) : $holding;
        });
        $order = array_flip(HamsRoomTypes::AREAS);

        return view('hams.locations.class-edit', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'class' => $class,
            'areas' => $all->sortBy([fn ($a, $b) => ($order[$a->area] ?? 9) <=> ($order[$b->area] ?? 9), fn ($a, $b) => strcasecmp($a->type, $b->type)])
                ->values()->groupBy(fn (object $row) => (string) $row->area),
            'looksAfter' => HamsCatalog::departments($property),
            'kitchen' => HamsRoomTypes::kitchen()->pluck('quantity', 'model_id'),
            'departments' => HamsDepartmentController::choices($property)->orderBy('name')->get(['id', 'name', 'hams_code']),
            'rooms' => DB::table('locations')->where('company_id', $property)->where('hams_type', 'room')->whereNull('deleted_at')->where('hams_room_class_id', $class->id)->count(),
        ]);
    }

    /** Saves the whole list of a room type. Its rooms and their assets stay as they are. */
    public function saveContents(Request $request, int $roomClass): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $class = $this->roomClass($property, $roomClass);
        $data = $request->validate([
            'rows' => ['present', 'array', 'max:500'],
            'rows.*.model_id' => ['required', 'integer', Rule::in(HamsCatalog::models($property)->pluck('models.id'))],
            'rows.*.area' => ['nullable', Rule::in(HamsRoomTypes::AREAS)],
            'rows.*.quantity' => ['nullable', 'integer', 'between:0,'.self::MAX_QUANTITY],
        ], ['rows.*.model_id.*' => trans('hams/assets.model_invalid'), 'rows.*.area.*' => trans('hams/room-classes.area_invalid'),
            'rows.*.quantity.*' => trans('hams/room-classes.quantity_invalid', ['max' => self::MAX_QUANTITY])]);
        $rows = collect($data['rows'])->filter(fn (array $row, $key) => $request->boolean("rows.$key.on") && ($row['quantity'] ?? 0) > 0)
            ->map(fn (array $row) => (object) ['model_id' => (int) $row['model_id'], 'area' => ($row['area'] ?? null) ?: null, 'quantity' => (int) $row['quantity']])
            // The same model twice in one area is one row with both counts.
            ->groupBy(fn (object $row) => $row->model_id.'|'.$row->area)
            ->map(fn (Collection $same) => (object) ['model_id' => $same[0]->model_id, 'area' => $same[0]->area,
                'quantity' => min(self::MAX_QUANTITY, (int) $same->sum('quantity'))])->values();
        DB::transaction(function () use ($class, $rows) {
            DB::table('hams_room_classes')->where('id', $class->id)->lockForUpdate()->value('id');
            DB::table('hams_room_class_items')->where('room_class_id', $class->id)->delete();
            self::insertItems($class->id, $rows);
            DB::table('hams_room_classes')->where('id', $class->id)->update(['updated_at' => now()]);
        });

        return to_route('hams.locations.classes.index')->with('success', trans('hams/room-classes.contents_saved', ['name' => $class->name,
            'assets' => trans_choice('hams/room-classes.asset_count', $rows->sum('quantity'), ['count' => $rows->sum('quantity')])]));
    }

    /** Room classes of a property. */
    public static function classes(int $property): Builder
    {
        return DB::table('hams_room_classes')->where('company_id', $property);
    }

    /**
     * What the given classes hold: one row per model and area with its quantity, category and tag code, in the order one
     * walks through a room. Deleted models are left out.
     *
     * @param  array<int, int>  $classes
     */
    public static function items(array $classes): Collection
    {
        return DB::table('hams_room_class_items')->join('models', 'models.id', '=', 'hams_room_class_items.model_id')
            ->join('categories', 'categories.id', '=', 'models.category_id')
            ->whereIn('hams_room_class_items.room_class_id', $classes)->whereNull('models.deleted_at')->whereNull('categories.deleted_at')
            ->orderBy('categories.name')->orderBy('models.name')
            ->get(['hams_room_class_items.room_class_id', 'hams_room_class_items.model_id', 'hams_room_class_items.quantity',
                'models.name as model', 'models.fieldset_id', 'categories.id as type_id', 'categories.name as type', 'categories.hams_code as type_code', 'categories.hams_company_id as own',
                DB::raw('COALESCE('.DB::getTablePrefix().'hams_room_class_items.hams_area, '.DB::getTablePrefix().'categories.hams_area) as area')])
            ->sortBy(fn ($item) => $item->area === null ? count(HamsRoomTypes::AREAS) : array_search($item->area, HamsRoomTypes::AREAS, true))->values();
    }

    /** Value of a room type choice that is one of the usual types, before the property has its own copy: "usual:Standard". */
    private const USUAL = 'usual:';

    /**
     * The property's room types for the room forms, each with a short summary such as "Standard, 30 assets, no kitchen".
     *
     * @return Collection<int|string, object> name, label, kitchen and areas, by id
     */
    public static function choices(int $property): Collection
    {
        $classes = self::classes($property)->orderBy('name')->pluck('name', 'id');
        $items = self::items($classes->keys()->all())->groupBy('room_class_id');

        return $classes->map(fn (string $name, int $id) => self::choice($name, $items->get($id, collect())));
    }

    /**
     * The usual room types in the same form, keyed "usual:Standard".
     *
     * @return Collection<string, object>
     */
    public static function usualChoices(): Collection
    {
        return HamsRoomTypes::usual()->mapWithKeys(fn (Collection $rows, string $name) => [self::USUAL.$name => self::choice($name, $rows)]);
    }

    private static function choice(string $name, Collection $items): object
    {
        $count = (int) $items->sum('quantity');
        $kitchen = $items->contains('area', 'kitchen');

        return (object) ['name' => $name, 'kitchen' => $kitchen, 'areas' => self::byArea($items), 'label' => $count === 0 ? trans('hams/room-classes.summary_empty', ['name' => $name])
            : trans($kitchen ? 'hams/room-classes.summary_kitchen' : 'hams/room-classes.summary', ['name' => $name,
                'assets' => trans_choice('hams/room-classes.asset_count', $count, ['count' => $count])])];
    }

    /**
     * What a room type holds, for reading: asset type => quantity in each area, in the order one walks through a room.
     *
     * @return Collection<string, Collection<int|string, int>>
     */
    public static function byArea(Collection $items): Collection
    {
        $areas = $items->groupBy(fn (object $item) => (string) $item->area);

        return collect([...HamsRoomTypes::AREAS, ''])->filter(fn (string $area) => $areas->has($area))->mapWithKeys(fn (string $area) => [
            $area => $areas[$area]->groupBy('type')->map(fn (Collection $rows) => (int) $rows->sum('quantity')),
        ]);
    }

    /**
     * Rules of the room type on Add room and Add several rooms: one of the property's types, one of the usual ones, or
     * "new" with the new type's fields. Only guest rooms have a type, so for other spaces what was sent is left out.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function choiceRules(Request $request, int $property): array
    {
        if ($request->input('type') !== 'guest_room') {
            return [];
        }
        $name = $request->input('new_type_name');
        $taken = is_string($name) && self::nameTaken($property, self::tidy($name)) ? [$name] : [];

        return [
            'room_class_id' => ['required', Rule::in(['new', ...self::copyable($property)])],
            ...$request->input('room_class_id') === 'new'
                ? ['new_type_name' => ['required', 'string', 'max:50', Rule::notIn($taken)], ...self::copyRules($property)] : [],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return array_map('trans', [
            'room_class_id.required' => 'hams/room-classes.class_required', 'room_class_id.*' => 'hams/room-classes.class_invalid',
            'new_type_name.required' => 'hams/room-classes.new_name_required', 'new_type_name.not_in' => 'hams/room-classes.name_taken', 'new_type_copy.*' => 'hams/room-classes.class_invalid',
        ]);
    }

    /**
     * The room type validated by choiceRules(), made first when it is new or usual. Call it inside a transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public static function chosen(int $property, array $data): ?int
    {
        $choice = (string) ($data['room_class_id'] ?? '');
        if ($choice === 'new') {
            return self::create($property, self::tidy($data['new_type_name']), 'new_type_name',
                self::contents($property, $data['new_type_copy'] ?? null, (bool) ($data['new_type_kitchen'] ?? false)));
        }
        if (str_starts_with($choice, self::USUAL)) {
            self::addUsual($property);

            return (int) self::classes($property)->whereRaw('lower(name) = ?', [mb_strtolower(substr($choice, strlen(self::USUAL)))])->value('id');
        }

        return $choice === '' ? null : (int) $choice;
    }

    /** The name of the chosen room type, which may not be saved yet, for the preview of several rooms. */
    public static function chosenName(int $property, array $data): ?string
    {
        $choice = (string) ($data['room_class_id'] ?? '');

        return match (true) {
            $choice === '' => null,
            $choice === 'new' => self::tidy($data['new_type_name']),
            str_starts_with($choice, self::USUAL) => substr($choice, strlen(self::USUAL)),
            default => self::classes($property)->where('id', (int) $choice)->value('name'),
        };
    }

    /** @return array<string, array<int, mixed>> */
    private static function copyRules(int $property): array
    {
        return ['new_type_copy' => ['nullable', Rule::in(self::copyable($property))], 'new_type_kitchen' => ['nullable', 'boolean']];
    }

    /** @return array<int, string> the property's own room types and the usual ones, as sent by the forms */
    private static function copyable(int $property): array
    {
        return [...self::classes($property)->pluck('id')->map(fn ($id) => (string) $id)->all(),
            ...array_map(fn (string $name) => self::USUAL.$name, array_keys(HamsRoomTypes::USUAL))];
    }

    /**
     * What a room type gets when it copies another one. With $kitchen on or off, the kitchen is added or left out;
     * null copies it as it is.
     *
     * @return Collection<int, object> rows with model_id, quantity and area
     */
    private static function contents(int $property, ?string $copy, ?bool $kitchen = null): Collection
    {
        $rows = match (true) {
            ! $copy => collect(),
            str_starts_with($copy, self::USUAL) => HamsRoomTypes::usual()->get(substr($copy, strlen(self::USUAL))),
            default => self::items(self::classes($property)->where('id', (int) $copy)->pluck('id')->all()),
        };
        if ($kitchen === false) {
            return $rows->where('area', '!=', 'kitchen')->values();
        }

        return $kitchen && ! $rows->contains('area', 'kitchen') ? $rows->concat(HamsRoomTypes::kitchen()) : $rows;
    }

    private static function create(int $property, string $name, string $field, Collection $contents): int
    {
        try {
            $id = DB::table('hams_room_classes')->insertGetId(['company_id' => $property, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$field => trans('hams/room-classes.name_taken')]);
        }
        self::insertItems($id, $contents);

        return $id;
    }

    /**
     * Adds the usual room types the property does not have yet.
     *
     * @return array<int, string> the names added
     */
    private static function addUsual(int $property): array
    {
        $added = [];
        foreach (HamsRoomTypes::usual() as $name => $contents) {
            if (! self::nameTaken($property, $name)
                && DB::table('hams_room_classes')->insertOrIgnore(['company_id' => $property, 'name' => $name, 'created_at' => now(), 'updated_at' => now()])) {
                self::insertItems((int) self::classes($property)->where('name', $name)->value('id'), $contents);
                $added[] = $name;
            }
        }

        return $added;
    }

    private static function insertItems(int $class, Collection $rows): void
    {
        DB::table('hams_room_class_items')->insert($rows->map(fn (object $row) => ['room_class_id' => $class, 'model_id' => $row->model_id,
            'quantity' => $row->quantity, 'hams_area' => $row->area, 'created_at' => now(), 'updated_at' => now()])->values()->all());
    }

    /**
     * Says which asset types of the usual room types the shared list does not have, so a short list is never a surprise.
     *
     * @param  array<int, string>  $names
     */
    private static function leftOut(array $names): string
    {
        $types = array_unique(array_merge(...array_map([HamsRoomTypes::class, 'missingTypes'], $names)));

        return $types === [] ? '' : trans('hams/room-classes.left_out', ['types' => implode(', ', $types)]);
    }

    private static function tidy(string $name): string
    {
        return preg_replace('/\s+/', ' ', trim($name));
    }

    private static function nameTaken(int $property, string $name, ?int $except = null): bool
    {
        return self::classes($property)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($except, fn ($q, $id) => $q->where('id', '!=', $id))->exists();
    }

    /**
     * Room class of a room being edited: one of the property's own classes.
     *
     * @return array<int, mixed>
     */
    public static function rule(int $property): array
    {
        return ['nullable', 'integer', Rule::in(self::classes($property)->pluck('id')->all())];
    }

    private function roomClass(int $property, int $id): object
    {
        return self::classes($property)->where('id', $id)->first(['id', 'name']) ?? abort(404);
    }

    private function validName(Request $request, int $property, ?int $except = null, string $bag = 'default'): string
    {
        $request->merge(['name' => is_string($request->input('name')) ? self::tidy($request->input('name')) : $request->input('name')]);
        $name = $request->validateWithBag($bag, ['name' => ['required', 'string', 'max:50']])['name'];
        if (self::nameTaken($property, $name, $except)) {
            throw ValidationException::withMessages(['name' => trans('hams/room-classes.name_taken')])->errorBag($bag);
        }

        return $name;
    }
}
