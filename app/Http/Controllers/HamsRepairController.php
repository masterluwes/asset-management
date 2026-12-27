<?php

namespace App\Http\Controllers;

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
 * An asset's way through a repair: anyone of the property reports a problem, people who manage assets send it for repair
 * and put it back in use, and Maintenance marks it started and fixed. Every step is in the asset's history.
 */
class HamsRepairController extends Controller
{
    use ResolvesHamsProperty;

    /** Seen outside an inspection: it joins the assets to send for repair. */
    public function report(Request $request, int $asset): RedirectResponse
    {
        $property = $this->propertyId();
        $data = $request->validate([
            'problem' => ['required', 'string', 'max:500'],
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
                'reported_at' => now(), 'reported_by_name' => HamsRepairs::me(),
            ]);
            HamsAssetRecordController::record($property, $asset, 'problem_reported', null, null, trim($data['problem']));
        });

        return to_route('hams.assets.show', $asset)->with('success', trans('hams/repairs.reported'));
    }

    /** A photo of a problem, looked up in the user's own property only. */
    public function photo(string $name): StreamedResponse
    {
        $path = HamsPhotos::problemPath($this->propertyId(), $name);
        abort_unless(Storage::exists($path), 404);

        return Storage::response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Sends one asset, or all ticked ones, for repair. Those already in repair or retired are left as they are. */
    public function send(Request $request): RedirectResponse
    {
        $property = $this->managedProperty();
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer', 'distinct'],
            'problem' => ['nullable', 'string', 'max:500'], 'urgent' => ['nullable', 'boolean'], 'room_blocked' => ['nullable', 'boolean'],
        ], ['ids.required' => trans('hams/repairs.choose')]);
        $status = HamsRepairs::statusToSend();

        $sent = DB::transaction(function () use ($property, $data, $status) {
            $sent = 0;
            foreach ($data['ids'] as $id) {
                $record = $this->locked($property, (int) $id);
                if (in_array($record->state, ['repair', 'retired'], true)) {
                    continue;
                }
                $problem = trim((string) ($data['problem'] ?? '')) ?: ($record->problem ?: $record->condition_note);
                $row = ['problem' => $problem, 'sent_at' => now(), 'sent_by_name' => HamsRepairs::me(), 'previous_status_id' => $record->status_id,
                    'urgent' => (bool) ($data['urgent'] ?? $record->urgent), 'room_blocked' => (bool) ($data['room_blocked'] ?? $record->room_blocked)];
                $open = HamsRepairs::open($property)->where('asset_id', $record->id)->whereNull('sent_at')->value('id');
                $open ? DB::table('hams_repairs')->where('id', $open)->update($row)
                    : DB::table('hams_repairs')->insert($row + ['company_id' => $property, 'asset_id' => $record->id,
                        'reported_at' => $record->condition_at ?: now(), 'reported_by_name' => $record->condition_by ?: HamsRepairs::me()]);
                $this->setStatus($property, $record, $status, 'sent_for_repair', $problem);
                $sent++;
            }

            return $sent;
        });

        return back()->with('success', $sent ? trans_choice('hams/repairs.sent', $sent, ['count' => $sent]) : trans('hams/repairs.none_sent'));
    }

    /** Maintenance, or someone who manages assets, starts the repair. */
    public function start(int $asset): RedirectResponse
    {
        return $this->step($asset, 'started', 'repair_started', null);
    }

    public function fixed(Request $request, int $asset): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->step($asset, 'fixed', 'repair_fixed', trim((string) ($data['note'] ?? '')) ?: null);
    }

    /** Back in use after a repair, or "Nothing is wrong": the older inspection result no longer counts. */
    public function backInUse(int $asset): RedirectResponse
    {
        $property = $this->managedProperty();
        $changed = DB::transaction(function () use ($property, $asset) {
            $record = $this->locked($property, $asset);
            $this->refuseRetired($record);
            if (! in_array($record->state, ['repair', 'send', 'missing'], true)) {
                return false;
            }
            $previous = HamsRepairs::open($property)->where('asset_id', $asset)->value('previous_status_id');
            if (! HamsRepairs::open($property)->where('asset_id', $asset)->exists()) {
                DB::table('hams_repairs')->insert(['company_id' => $property, 'asset_id' => $asset, 'problem' => $record->condition_note]);
            }
            HamsRepairs::close($property, $asset);
            $usable = HamsAssetController::statuses()->where('deployable', 1);
            $status = $record->state !== 'repair' ? null : ((clone $usable)->where('id', $previous)->first(['id', 'name'])
                ?? $usable->orderByRaw("CASE WHEN name = 'In use' THEN 0 ELSE 1 END")->orderBy('id')->first(['id', 'name']));
            $this->setStatus($property, $record, $status, 'back_in_use', null);

            return true;
        });

        return back()->with('success', trans($changed ? 'hams/repairs.back_done' : 'hams/repairs.back_already'));
    }

    private function step(int $asset, string $step, string $action, ?string $note): RedirectResponse
    {
        $property = $this->propertyId();
        abort_unless($this->canManageAssets() || auth()->user()->hasHamsAccess(['maintenance']), 403);
        DB::transaction(function () use ($property, $asset, $step, $action, $note) {
            $record = $this->locked($property, $asset);
            if ($record->state !== 'repair') {
                throw ValidationException::withMessages(['asset' => trans('hams/repairs.not_in_repair')]);
            }
            $open = HamsRepairs::open($property)->where('asset_id', $asset)->first();
            // Set to a repair status on the Edit page: there is no repair yet to write the step on.
            $id = $open->id ?? DB::table('hams_repairs')->insertGetId(['company_id' => $property, 'asset_id' => $asset, 'sent_at' => now(), 'sent_by_name' => HamsRepairs::me()]);
            if ($open?->{$step.'_at'}) {
                return;
            }
            if ($open?->fixed_at) {
                throw ValidationException::withMessages(['asset' => trans('hams/repairs.already_fixed')]);
            }
            DB::table('hams_repairs')->where('id', $id)->update([$step.'_at' => now(), $step.'_by_name' => HamsRepairs::me()] + ($step === 'fixed' ? ['fixed_note' => $note] : []));
            HamsAssetRecordController::record($property, $asset, $action, null, null, $note);
        });

        return back()->with('success', trans('hams/repairs.'.$step.'_done'));
    }

    private function refuseRetired(object $record): void
    {
        if ($record->state === 'retired') {
            throw ValidationException::withMessages(['asset' => trans('hams/assets.retired_locked')]);
        }
    }

    private function setStatus(int $property, object $record, ?object $status, string $action, ?string $reason): void
    {
        if ($status) {
            DB::table('assets')->where('id', $record->id)->update(['status_id' => $status->id, 'updated_at' => now()]);
        }
        HamsAssetRecordController::record($property, $record->id, $action,
            $status ? ['Status' => ['old' => $record->status, 'new' => $status->name]] : null, null, $reason);
    }

    private function locked(int $property, int $asset): object
    {
        return HamsAssetRecordController::details(HamsAssetRecordController::asset($property, $asset, true));
    }
}
