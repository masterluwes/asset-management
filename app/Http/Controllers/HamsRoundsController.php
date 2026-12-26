<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResolvesHamsProperty;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Who inspects which floor; each person's dashboard then shows only the rooms due on their floors. Property Admin only. */
class HamsRoundsController extends Controller
{
    use ResolvesHamsProperty;

    public function edit(): View
    {
        $property = $this->propertyId(['property']);

        return view('hams.inspections.rounds', [
            'floors' => $this->floors($property),
            'people' => $this->people($property),
            'assigned' => DB::table('hams_floor_staff')->where('company_id', $property)->get()->groupBy('floor_id')->map->pluck('user_id'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $property = $this->propertyId(['property']);
        $request->validate(['floors' => ['nullable', 'array'], 'floors.*' => ['array'], 'floors.*.*' => ['integer']]);
        $people = $this->people($property)->pluck('id');
        // Only this property's floors and people are read, so an id from elsewhere is ignored.
        $rows = $this->floors($property)->flatMap(fn ($floor) => $people->intersect($request->input("floors.$floor->id", []))
            ->map(fn ($user) => ['company_id' => $property, 'floor_id' => $floor->id, 'user_id' => $user]));
        DB::transaction(function () use ($property, $rows) {
            DB::table('hams_floor_staff')->where('company_id', $property)->delete();
            DB::table('hams_floor_staff')->insert($rows->all());
        });

        return to_route('hams.inspections.index')->with('success', trans('hams/inspections.rounds_saved'));
    }

    private function floors(int $property): Collection
    {
        return DB::table('locations')->where('company_id', $property)->where('hams_type', 'floor')->whereNull('deleted_at')
            ->orderBy('hams_sort_order')->orderBy('name')->get(['id', 'name']);
    }

    private function people(int $property): Collection
    {
        return User::query()->where('activated', 1)->whereHas('companies', fn ($query) => $query->where('companies.id', $property))
            ->orderBy('first_name')->orderBy('last_name')->get()
            ->filter(fn ($user) => $user->hamsRole() !== 'property' && $user->hamsCan('inspect_rooms'))->values();
    }
}
