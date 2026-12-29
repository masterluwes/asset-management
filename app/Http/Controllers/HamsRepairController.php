<?php

namespace App\Http\Controllers;

use App\Helpers\HamsAlerts;
use App\Helpers\HamsPhotos;
use App\Helpers\HamsRepairs;
use App\Http\Traits\ResolvesHamsProperty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * An asset's way through a repair, between Staff and Maintenance: anyone of the property reports a problem, Maintenance
 * marks it started and fixed, and Staff check it and put it back in use or return it. Property Admins only watch.
 * Every step is in the asset's history and alerts the other side.
 */
class HamsRepairController extends Controller
{
    use ResolvesHamsProperty;

    /** Seen outside an inspection: it joins the assets waiting for repair. */
    public function report(Request $request, int $asset): RedirectResponse
    {
        $property = $this->propertyId();
        $data = $request->validate([
            'problem' => ['required', 'string', 'max:500'],
            'urgent' => ['nullable', 'boolean'], 'room_blocked' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.HamsAssetController::PHOTO_KB],
        ], ['problem.required' => trans('hams/repairs.problem_required'), 'photo.*' => trans('hams/assets.photo_invalid')]);
        $photo = $request->file('photo');

        DB::transaction(function () use ($property, $asset, $data, $photo) {
            $record = $this->locked($property, $asset);
            $this->refuseRetired($record);
            if ($record->state === 'repair' || HamsRepairs::open($property)->where('asset_id', $asset)->exists()) {
                throw ValidationException::withMessages(['problem' => trans('hams/repairs.already_reported')]);
            }
            DB::table('hams_repairs')->insert([
                'company_id' => $property, 'asset_id' => $asset, 'problem' => trim($data['problem']),
                'photo' => $photo ? HamsPhotos::saveProblem($property, $photo) : null,
                'urgent' => (bool) ($data['urgent'] ?? false), 'room_blocked' => (bool) ($data['room_blocked'] ?? false),
                'reported_at' => now(), 'reported_by_name' => HamsRepairs::me(),
            ]);
            HamsAssetRecordController::record($property, $asset, 'problem_reported', null, null, trim($data['problem']));
        });
        HamsAlerts::reported($property, [$asset]);

        return to_route('hams.assets.show', $asset)->with('success', trans('hams/repairs.reported'));
    }

    /** A photo of a problem, looked up in the user's own property only. */
    public function photo(string $name): StreamedResponse
    {
        $path = HamsPhotos::problemPath($this->propertyId(), $name);
        abort_unless(Storage::exists($path), 404);

        return Storage::response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Maintenance starts the repair; the asset is "In repair" from here. */
    public function start(int $asset): RedirectResponse
    {
        return $this->step($asset, 'started', 'repair_started', null);
    }

    public function fixed(Request $request, int $asset): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->step($asset, 'fixed', 'repair_fixed', trim((string) ($data['note'] ?? '')) ?: null);
    }

    /** Staff checked the repair, or found that nothing is wrong or the asset is not missing: the older result no longer counts. */
    public function backInUse(int $asset): RedirectResponse
    {
        $property = $this->propertyId(['staff']);
        $changed = DB::transaction(function () use ($property, $asset) {
            $record = $this->locked($property, $asset);
            $this->refuseRetired($record);
            if (! in_array($record->state, ['repair', 'send', 'missing'], true)) {
                return false;
            }
            $this->refuseUnfixed($record);
            HamsRepairs::backInUse($property, $record);

            return true;
        });

        return back()->with('success', trans($changed ? 'hams/repairs.back_done' : 'hams/repairs.back_already'));
    }

    /** Staff checked the repair and it did not work: Maintenance gets it again. */
    public function reopen(Request $request, int $asset): RedirectResponse
    {
        $property = $this->propertyId(['staff']);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        DB::transaction(function () use ($property, $asset, $data) {
            $record = $this->locked($property, $asset);
            if ($record->state !== 'repair') {
                throw ValidationException::withMessages(['asset' => trans('hams/repairs.not_in_repair')]);
            }
            $this->refuseUnfixed($record);
            HamsRepairs::reopen($property, $asset, trim((string) ($data['note'] ?? '')) ?: null);
        });
        HamsAlerts::reopened($property, $asset);

        return back()->with('success', trans('hams/repairs.reopened_done'));
    }

    private function step(int $asset, string $step, string $action, ?string $note): RedirectResponse
    {
        $property = $this->propertyId(['maintenance']);
        $changed = DB::transaction(function () use ($property, $asset, $step, $action, $note) {
            $record = $this->locked($property, $asset);
            if (! in_array($record->state, ['send', 'repair'], true)) {
                throw ValidationException::withMessages(['asset' => trans('hams/repairs.not_in_repair')]);
            }
            $open = HamsRepairs::open($property)->where('asset_id', $asset)->first();
            if ($open?->{$step.'_at'}) {
                return false;
            }
            if ($open?->fixed_at) {
                throw ValidationException::withMessages(['asset' => trans('hams/repairs.already_fixed')]);
            }
            // Found by an inspection, or set to a repair status on the Edit page: there is no repair yet to write the step on.
            $id = $open->id ?? DB::table('hams_repairs')->insertGetId(['company_id' => $property, 'asset_id' => $asset]
                + ($record->state === 'send' ? ['problem' => $record->condition_note, 'reported_at' => $record->condition_at, 'reported_by_name' => $record->condition_by] : []));
            $status = null;
            $row = [$step.'_at' => now(), $step.'_by_name' => HamsRepairs::me()] + ($step === 'fixed' ? ['fixed_note' => $note] : []);
            if ($record->state === 'send') {
                $status = HamsRepairs::statusToSend();
                DB::table('assets')->where('id', $asset)->update(['status_id' => $status->id, 'updated_at' => now()]);
                $row['previous_status_id'] = $record->status_id;
            }
            if (! $open?->sent_at) {
                $row += ['sent_at' => now(), 'sent_by_name' => HamsRepairs::me()];
            }
            DB::table('hams_repairs')->where('id', $id)->update($row);
            HamsAssetRecordController::record($property, $asset, $action, $status ? ['Status' => ['old' => $record->status, 'new' => $status->name]] : null, null, $note);

            return true;
        });
        if ($changed && $step === 'fixed') {
            HamsAlerts::fixed($property, $asset);
        }

        return back()->with('success', trans('hams/repairs.'.$step.'_done'));
    }

    /** Maintenance is still working on it. */
    private function refuseUnfixed(object $record): void
    {
        if ($record->state === 'repair' && ! $record->fixed_at) {
            throw ValidationException::withMessages(['asset' => trans('hams/repairs.not_fixed')]);
        }
    }

    private function refuseRetired(object $record): void
    {
        if ($record->state === 'retired') {
            throw ValidationException::withMessages(['asset' => trans('hams/assets.retired_locked')]);
        }
    }

    private function locked(int $property, int $asset): object
    {
        return HamsAssetRecordController::details(HamsAssetRecordController::asset($property, $asset, true));
    }
}
