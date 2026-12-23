<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Room classes of the signed-in Property Admin's property (TI2-183), such as Standard or Executive, and what each holds:
 * models and quantities. Every room of a class can then be registered at once from the asset registry.
 */
class HamsRoomClassController extends Controller
{
    use ResolvesHamsProperty;

    /** Starter classes offered to a property with none yet. */
    public const STARTER = ['Standard', 'Executive', '1-bedroom', '2-bedroom'];

    /** Most of one model a room class may hold. */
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
            ...HamsAssetController::modelChoices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $name = $this->validName($request, $property);
        try {
            DB::table('hams_room_classes')->insert(['company_id' => $property, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => trans('hams/room-classes.name_taken')]);
        }

        return back()->with('success', trans('hams/room-classes.created', ['name' => $name]));
    }

    /** Adds the starter classes the property does not have yet. */
    public function starter(): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $existing = self::classes($property)->pluck('name')->map(fn ($name) => mb_strtolower($name))->all();
        $missing = array_values(array_filter(self::STARTER, fn ($name) => ! in_array(mb_strtolower($name), $existing, true)));
        DB::table('hams_room_classes')->insertOrIgnore(array_map(fn ($name) => ['company_id' => $property, 'name' => $name,
            'created_at' => now(), 'updated_at' => now()], $missing));

        return back()->with('success', trans_choice('hams/room-classes.starter_added', count($missing), ['count' => count($missing)]));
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

    /** Sets how many of a model the class holds; 0 takes the model off the list. */
    public function setItem(Request $request, int $roomClass): RedirectResponse
    {
        $property = $this->propertyFor('manage_rooms');
        $class = $this->roomClass($property, $roomClass);
        $data = $request->validate([
            'model_id' => HamsAssetController::modelRule(),
            'quantity' => ['required', 'integer', 'between:0,'.self::MAX_QUANTITY],
        ], [
            'model_id.*' => trans('hams/assets.model_invalid'),
            'quantity.*' => trans('hams/room-classes.quantity_invalid', ['max' => self::MAX_QUANTITY]),
        ]);
        $model = DB::table('models')->where('id', $data['model_id'])->value('name');
        if ((int) $data['quantity'] === 0) {
            DB::table('hams_room_class_items')->where('room_class_id', $roomClass)->where('model_id', $data['model_id'])->delete();

            return back()->with('success', trans('hams/room-classes.item_removed', ['model' => $model, 'name' => $class->name]));
        }
        DB::table('hams_room_class_items')->updateOrInsert(['room_class_id' => $roomClass, 'model_id' => $data['model_id']],
            ['quantity' => $data['quantity'], 'updated_at' => now(), 'created_at' => now()]);

        return back()->with('success', trans('hams/room-classes.item_saved', ['count' => $data['quantity'], 'model' => $model, 'name' => $class->name]));
    }

    /** Room classes of a property. */
    public static function classes(int $property): Builder
    {
        return DB::table('hams_room_classes')->where('company_id', $property);
    }

    /**
     * What the given classes hold: one row per model with its quantity, category and tag code. Deleted models are left out.
     *
     * @param  array<int, int>  $classes
     */
    public static function items(array $classes): \Illuminate\Support\Collection
    {
        return DB::table('hams_room_class_items')->join('models', 'models.id', '=', 'hams_room_class_items.model_id')
            ->join('categories', 'categories.id', '=', 'models.category_id')
            ->whereIn('hams_room_class_items.room_class_id', $classes)->whereNull('models.deleted_at')->whereNull('categories.deleted_at')
            ->orderBy('categories.name')->orderBy('models.name')
            ->get(['hams_room_class_items.room_class_id', 'hams_room_class_items.model_id', 'hams_room_class_items.quantity',
                'models.name as model', 'models.fieldset_id', 'categories.name as type', 'categories.hams_code as type_code']);
    }

    /**
     * Optional room class of a room: one of the property's own classes.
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
        $request->merge(['name' => is_string($request->input('name')) ? preg_replace('/\s+/', ' ', trim($request->input('name'))) : $request->input('name')]);
        $name = $request->validateWithBag($bag, ['name' => ['required', 'string', 'max:50']])['name'];
        if (self::classes($property)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($except, fn ($q, $id) => $q->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['name' => trans('hams/room-classes.name_taken')])->errorBag($bag);
        }

        return $name;
    }
}
