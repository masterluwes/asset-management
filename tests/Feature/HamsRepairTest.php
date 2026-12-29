<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Report a problem, send for repair, start, fixed, back in use, and the states the registry shows. */
class HamsRepairTest extends TestCase
{
    private int $property;

    private int $room;

    private int $inUse;

    private int $repair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->property = $this->property('HBR');
        $floor = DB::table('locations')->insertGetId(['name' => '3', 'company_id' => $this->property, 'hams_type' => 'floor', 'hams_sort_order' => 1]);
        $this->room = DB::table('locations')->insertGetId(['name' => '309', 'company_id' => $this->property, 'parent_id' => $floor, 'hams_type' => 'room',
            'hams_room_number' => '309', 'hams_room_key' => '309', 'hams_room_type' => 'guest_room']);
        $this->inUse = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->repair = Statuslabel::factory()->create(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0])->id;
    }

    private function property(string $code): int
    {
        return DB::table('companies')->insertGetId(['name' => 'Hotel '.$code, 'property_code' => $code, 'property_active' => 1, 'created_at' => now()]);
    }

    private function member(string $role, ?int $property = null): void
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $role], ['permissions' => '{}']));
        $user->companies()->attach($property ?? $this->property);
        $this->flushSession();
        $this->actingAs($user);
    }

    private function asset(string $tag, array $columns = []): int
    {
        $category = DB::table('categories')->insertGetId(['name' => 'Minibar', 'category_type' => 'asset', 'created_at' => now()]);

        return DB::table('assets')->insertGetId($columns + ['asset_tag' => $tag, 'company_id' => $this->property, 'location_id' => $this->room, 'status_id' => $this->inUse,
            'model_id' => DB::table('models')->insertGetId(['name' => 'Dometic', 'category_id' => $category, 'created_at' => now()]), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function inspected(int $asset, string $result, ?string $note = null, ?string $at = null): void
    {
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $this->property, 'room_id' => $this->room, 'checklist_id' => random_int(1, 9999999),
            'inspector_id' => 1, 'inspector_name' => 'Ana Cruz', 'inspector_role' => 'staff', 'submitted_at' => $at ?? now()]);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $this->property, 'asset_id' => $asset, 'result' => $result,
            'note' => $note, 'asset_tag' => 'X', 'room_number' => '309', 'floor_name' => '3', 'created_at' => now()]);
    }

    /** @return array<int, string> tags the registry lists for a chip */
    private function listed(string $state): array
    {
        return $this->get(route('hams.assets.index', ['state' => $state]))->assertOk()->viewData('assets')->pluck('asset_tag')->all();
    }

    public function test_staff_and_maintenance_take_a_problem_to_back_in_use_without_the_property_admin(): void
    {
        $minibar = $this->asset('HBR-MB-1');
        $this->inspected($minibar, 'defective', 'Door does not close', now()->subDays(3)->toDateTimeString());

        $this->member('Maintenance Personnel');
        $this->get(route('hams.workspace'))->assertOk()->assertSee(['Door does not close', 'action="'.route('hams.assets.start', $minibar).'"'], false);
        $this->get(route('hams.assets.show', $minibar))->assertOk()->assertSee('Start repair')->assertDontSee('Nothing is wrong');
        $this->post(route('hams.assets.start', $minibar))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $minibar, 'status_id' => $this->repair]);
        $this->post(route('hams.assets.fixed', $minibar), ['note' => 'New hinge'])->assertSessionHasNoErrors();
        // Whoever repaired it does not check it.
        $this->post(route('hams.assets.back', $minibar))->assertForbidden();

        $this->member('Staff');
        $this->get(route('hams.workspace'))->assertSee(['Fixed, ready to check', 'New hinge']);
        $this->get(route('hams.assets.show', $minibar))->assertSee(['Reported by Ana Cruz', 'New hinge', 'Back in use', 'Still broken']);
        $this->post(route('hams.assets.back', $minibar))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => $minibar, 'status_id' => $this->inUse]);
        $this->assertSame(['repair_started', 'repair_fixed', 'back_in_use'], DB::table('hams_asset_history')->where('asset_id', $minibar)->orderBy('id')->pluck('action')->all());

        // The old "Defective" no longer counts, a new one does.
        $this->member('Property Admin');
        $this->assertSame([[], []], [$this->listed('send'), $this->listed('repair')]);
        $this->travel(1)->minutes();
        $this->inspected($minibar, 'defective');
        $this->assertSame(['HBR-MB-1'], $this->listed('send'));
    }

    public function test_a_property_admin_only_watches_a_repair(): void
    {
        $minibar = $this->asset('HBR-MB-1');
        $this->inspected($minibar, 'defective', 'Door does not close', now()->subDays(3)->toDateTimeString());
        $this->member('Property Admin');

        $this->get(route('hams.workspace'))->assertSee('Door does not close');
        $this->get(route('hams.assets.index', ['state' => 'send']))->assertSee(['Door does not close', '3 days', 'Waiting for repair']);
        $this->get(route('hams.assets.show', $minibar))->assertSee('Door does not close')->assertDontSee(['Start repair', 'Nothing is wrong', 'Send for repair']);
        foreach (['start', 'fixed', 'back', 'reopen'] as $step) {
            $this->post(route('hams.assets.'.$step, $minibar))->assertForbidden();
        }
        $this->assertDatabaseHas('assets', ['id' => $minibar, 'status_id' => $this->inUse]);
    }

    public function test_a_repair_that_did_not_work_goes_back_to_maintenance(): void
    {
        $minibar = $this->asset('HBR-MB-1');
        $this->member('Staff');
        $this->post(route('hams.assets.report', $minibar), ['problem' => 'Not cold', 'urgent' => 1, 'room_blocked' => 1])->assertSessionHasNoErrors();
        $this->member('Maintenance Personnel');
        $this->get(route('hams.assets.show', $minibar))->assertSee(['Urgent', 'Room cannot be sold']);
        $this->post(route('hams.assets.start', $minibar));
        $this->post(route('hams.assets.reopen', $minibar))->assertForbidden();

        $this->member('Staff');
        foreach (['back', 'reopen'] as $early) {
            $this->post(route('hams.assets.'.$early, $minibar))->assertSessionHasErrors(['asset' => trans('hams/repairs.not_fixed')]);
        }

        $this->member('Maintenance Personnel');
        $this->post(route('hams.assets.fixed', $minibar));
        $this->member('Staff');
        $this->post(route('hams.assets.reopen', $minibar), ['note' => 'Warm again'])->assertSessionHasNoErrors();

        $this->member('Maintenance Personnel');
        $this->get(route('hams.workspace'))->assertSee(['Warm again', 'action="'.route('hams.assets.start', $minibar).'"'], false);
        $this->post(route('hams.assets.start', $minibar))->assertSessionHasNoErrors();
        $this->post(route('hams.assets.fixed', $minibar))->assertSessionHasNoErrors();
        $this->member('Staff');
        $this->post(route('hams.assets.back', $minibar))->assertSessionHasNoErrors();
        $this->assertSame(['problem_reported', 'repair_started', 'repair_fixed', 'repair_reopened', 'repair_started', 'repair_fixed', 'back_in_use'],
            DB::table('hams_asset_history')->where('asset_id', $minibar)->orderBy('id')->pluck('action')->all());
        $this->assertSame(1, DB::table('hams_repairs')->count());
    }

    public function test_staff_report_a_problem_once_and_only_on_their_own_property(): void
    {
        $minibar = $this->asset('HBR-MB-1');
        $this->member('Staff');
        $this->get(route('hams.assets.show', $minibar))->assertSee('Report a problem');
        $this->post(route('hams.assets.report', $minibar))->assertSessionHasErrors('problem');
        $this->post(route('hams.assets.report', $minibar), ['problem' => 'Not cold'])->assertSessionHasNoErrors();
        $this->post(route('hams.assets.report', $minibar), ['problem' => 'Again'])->assertSessionHasErrors('problem');
        $this->post(route('hams.assets.start', $minibar))->assertForbidden();

        $other = $this->property('MNL');
        $this->member('Staff', $other);
        foreach (['report' => ['problem' => 'x'], 'back' => [], 'reopen' => []] as $step => $data) {
            $this->post(route('hams.assets.'.$step, $minibar), $data)->assertNotFound();
        }
        $this->member('Maintenance Personnel', $other);
        foreach (['start', 'fixed'] as $step) {
            $this->post(route('hams.assets.'.$step, $minibar))->assertNotFound();
        }
        $this->assertDatabaseHas('assets', ['id' => $minibar, 'status_id' => $this->inUse]);

        // "Nothing is wrong" clears it.
        $this->member('Staff');
        $this->post(route('hams.assets.back', $minibar));
        $this->member('Property Admin');
        $this->assertSame([], $this->listed('send'));
    }

    public function test_a_new_installation_without_a_repair_status_can_start_a_repair(): void
    {
        DB::table('status_labels')->where('id', $this->repair)->delete();
        [$first, $second] = [$this->asset('HBR-1'), $this->asset('HBR-2')];
        $this->member('Staff');
        foreach ([$first, $second] as $asset) {
            $this->post(route('hams.assets.report', $asset), ['problem' => 'No power'])->assertSessionHasNoErrors();
        }
        // Only starting a repair adds the status.
        $this->assertFalse(DB::table('status_labels')->where('name', 'For maintenance')->exists());

        $this->member('Maintenance Personnel');
        $this->post(route('hams.assets.start', $first))->assertSessionHasNoErrors();
        // A quick fix needs no "Start repair" first.
        $this->post(route('hams.assets.fixed', $second))->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('status_labels')->where('name', 'For maintenance')->count());
        $this->member('Property Admin');
        $this->assertEqualsCanonicalizing(['HBR-1', 'HBR-2'], $this->listed('repair'));
    }

    public function test_steps_that_no_longer_fit_the_asset_are_refused(): void
    {
        $asset = $this->asset('HBR-1');
        $this->member('Staff');
        $this->post(route('hams.assets.back', $asset))->assertSessionHas('success', trans('hams/repairs.back_already'));
        $this->post(route('hams.assets.report', $asset), ['problem' => 'Broken']);
        $this->member('Maintenance Personnel');
        $this->post(route('hams.assets.fixed', $asset))->assertSessionHasNoErrors();
        $this->post(route('hams.assets.start', $asset))->assertSessionHasErrors(['asset' => trans('hams/repairs.already_fixed')]);
        $this->assertNull(DB::table('hams_repairs')->value('started_at'));
        $this->post(route('hams.assets.start', $this->asset('HBR-3')))->assertSessionHasErrors(['asset' => trans('hams/repairs.not_in_repair')]);

        $retired = $this->asset('HBR-2', ['status_id' => Statuslabel::factory()->create(['deployable' => 0, 'pending' => 0, 'archived' => 1])->id]);
        $this->member('Staff');
        $this->post(route('hams.assets.report', $retired), ['problem' => 'Broken'])->assertSessionHasErrors(['asset' => trans('hams/assets.retired_locked')]);
        $this->assertSame(0, DB::table('hams_repairs')->where('asset_id', $retired)->count());
    }

    public function test_an_asset_in_repair_that_an_inspection_cannot_find_shows_both(): void
    {
        [$found, $lost] = [$this->asset('HBR-1', ['status_id' => $this->repair]), $this->asset('HBR-2', ['status_id' => $this->repair])];
        $this->inspected($found, 'missing');
        $this->travel(1)->minutes();
        foreach ([$found, $lost] as $asset) {
            DB::table('hams_repairs')->insert(['company_id' => $this->property, 'asset_id' => $asset, 'sent_at' => now()]);
        }
        $this->travel(1)->minutes();
        $this->inspected($lost, 'missing');
        $this->member('Property Admin');

        // Missing before it was sent no longer counts. The repair list and the full list both show it.
        foreach ([[], ['state' => 'repair']] as $query) {
            $page = $this->get(route('hams.assets.index', $query))->assertOk()->getContent();
            $this->assertSame(1, substr_count($page, 'data-tone="missing"'));
        }
    }

    public function test_the_registry_chips_count_every_state_once_and_leave_mistakes_out(): void
    {
        [$ok, $broken, $gone, , $retired] = [$this->asset('A-1'), $this->asset('A-2'), $this->asset('A-3'), $this->asset('A-4', ['status_id' => $this->repair]),
            $this->asset('A-5', ['status_id' => Statuslabel::factory()->archived()->create(['name' => 'Retired'])->id])];
        $this->asset('A-6', ['status_id' => DB::table('assets')->where('id', $retired)->value('status_id'), 'hams_mistake' => true]);
        $this->inspected($ok, 'working');
        $this->inspected($broken, 'defective');
        $this->inspected($gone, 'missing');
        $this->member('Property Admin');

        $counts = $this->get(route('hams.assets.index'))->assertOk()->assertSee('4 assets at Hotel HBR')->viewData('counts');
        $this->assertEquals(['all' => 4, 'send' => 1, 'repair' => 1, 'missing' => 1, 'never' => 1, 'retired' => 1, 'ok' => 1], $counts->map(fn ($count) => (int) $count)->all());
        $this->assertSame(['A-4'], $this->listed('never'));
        $this->assertSame(['A-5'], $this->listed('retired'));
        // The link back from an asset opens the list as it was left.
        $this->get(route('hams.assets.show', $ok))->assertSee(e(route('hams.assets.index', ['state' => 'retired'])), false);

        foreach (['room', 'asset', 'type', 'waiting', 'x'] as $sort) {
            $this->get(route('hams.assets.index', ['sort' => $sort, 'dir' => 'desc', 'state' => 'repair']))->assertOk();
        }
    }
}
