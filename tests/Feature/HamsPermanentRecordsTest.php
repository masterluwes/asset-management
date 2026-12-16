<?php

namespace Tests\Feature;

use App\Helpers\PermanentRecords;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

/**
 * Inspections, their results and history are permanent (TI2-34).
 */
class HamsPermanentRecordsTest extends TestCase
{
    use BuildsHamsRooms;
    use WithConsoleEvents;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
    }

    public function test_no_role_super_admin_included_can_edit_or_delete_an_inspection_and_each_attempt_is_recorded(): void
    {
        $this->inspected($this->room('301'), '2026-12-01 08:00:00');
        $inspection = DB::table('hams_inspections')->value('id');

        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin);
        foreach (['put', 'patch', 'delete'] as $method) {
            $this->{$method}(route('hams.inspections.show', $inspection), ['submitted_at' => '2020-01-01 00:00:00'])->assertStatus(405);
            // There is no inspection API at all: not found or not allowed, never a change.
            $this->assertContains($this->{$method.'Json'}('/api/v1/inspections/'.$inspection)->status(), [404, 405]);
        }

        $this->assertSame('2026-12-01 08:00:00', DB::table('hams_inspections')->value('submitted_at'));
        $this->assertDatabaseHas('action_logs', ['action_type' => 'change refused', 'created_by' => $admin->id, 'note' => "DELETE /inspections/$inspection"]);
        $this->assertSame(3, $this->refusals()->where('note', 'like', '% /inspections/'.$inspection)->count());
    }

    public function test_history_cannot_be_changed_or_deleted_through_the_api(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAs(User::factory()->superuser()->create());

        $this->deleteJson(route('api.assets.history', $asset))->assertStatus(405);
        $this->patchJson(route('api.assets.history', $asset))->assertStatus(405);

        $this->assertSame(2, $this->refusals()->where('note', 'like', "% /api/v1/hardware/{$asset->id}/history")->count());
    }

    public function test_a_history_entry_cannot_be_deleted_hidden_or_force_deleted(): void
    {
        $entry = Actionlog::factory()->create();
        $this->actingAs($admin = User::factory()->superuser()->create());

        foreach (['delete', 'forceDelete'] as $method) {
            $this->assertForbidden(fn () => $entry->fresh()->{$method}());
        }

        $this->assertDatabaseHas('action_logs', ['id' => $entry->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('action_logs', ['action_type' => 'change refused', 'created_by' => $admin->id, 'note' => "delete history entry #{$entry->id}"]);
    }

    public function test_snipe_it_commands_that_remove_records_or_history_refuse_to_run_and_are_recorded(): void
    {
        foreach (PermanentRecords::DISABLED_COMMANDS as $command) {
            $this->assertForbidden(fn () => Artisan::call($command, ['--no-interaction' => true]));
            $this->assertTrue($this->refusals()->where('note', 'like', "run $command (console: %)")->exists(), $command);
        }
    }

    public function test_the_database_refuses_direct_changes_and_deletion_of_inspections_and_results(): void
    {
        $this->requireTriggers();
        $this->inspected($this->room('301'), '2026-12-01 08:00:00');
        $inspection = DB::table('hams_inspections')->value('id');
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $this->property, 'asset_id' => 1,
            'result' => 'working', 'asset_tag' => 'TV-1', 'room_number' => '301', 'created_at' => now()]);

        $this->assertRefused(fn () => DB::table('hams_inspections')->update(['inspector_name' => 'Someone else']));
        $this->assertRefused(fn () => DB::table('hams_inspections')->delete());
        $this->assertRefused(fn () => DB::table('hams_inspection_results')->update(['result' => 'missing']));
        $this->assertRefused(fn () => DB::table('hams_inspection_results')->delete());

        $this->assertDatabaseHas('hams_inspections', ['id' => $inspection, 'inspector_name' => 'Someone']);
        $this->assertDatabaseHas('hams_inspection_results', ['inspection_id' => $inspection, 'result' => 'working']);
    }

    public function test_the_database_refuses_deleting_or_hiding_history_but_lets_snipe_it_move_an_entry(): void
    {
        $this->requireTriggers();
        $entry = Actionlog::factory()->create();

        $this->assertRefused(fn () => DB::table('action_logs')->where('id', $entry->id)->delete());
        $this->assertRefused(fn () => DB::table('action_logs')->where('id', $entry->id)->update(['deleted_at' => now()]));

        // Merging users moves their entries to the kept user.
        DB::table('action_logs')->where('id', $entry->id)->update(['target_id' => 12345]);
        $this->assertDatabaseHas('action_logs', ['id' => $entry->id, 'target_id' => 12345, 'deleted_at' => null]);
    }

    public function test_assets_users_rooms_and_properties_named_by_an_inspection_or_history_cannot_be_deleted(): void
    {
        $this->requireTriggers();
        $inspector = $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $checklist = DB::table('hams_room_checklists')->insertGetId(['company_id' => $this->property, 'room_id' => $room,
            'opened_by' => $inspector->id, 'opened_by_name' => 'Ana Cruz', 'asset_ids' => "[$tv]", 'opened_at' => now()]);
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $this->property, 'room_id' => $room, 'checklist_id' => $checklist,
            'inspector_id' => $inspector->id, 'inspector_name' => 'Ana Cruz', 'inspector_role' => 'staff', 'submitted_at' => now()]);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $this->property, 'asset_id' => $tv,
            'result' => 'working', 'asset_tag' => 'TV-1', 'room_number' => '301', 'created_at' => now()]);

        $this->assertRefused(fn () => DB::table('assets')->where('id', $tv)->delete());
        $this->assertRefused(fn () => DB::table('users')->where('id', $inspector->id)->delete());
        $this->assertRefused(fn () => DB::table('locations')->where('id', $room)->delete());
        $this->assertRefused(fn () => DB::table('companies')->where('id', $this->property)->delete());

        // An asset nothing names can still be removed.
        $unused = Asset::factory()->create();
        DB::table('assets')->where('id', $unused->id)->delete();
        $this->assertDatabaseMissing('assets', ['id' => $unused->id]);
    }

    public function test_a_refusal_by_the_database_is_recorded_when_the_app_reports_it(): void
    {
        $this->requireTriggers();
        $entry = Actionlog::factory()->create();

        try {
            DB::table('action_logs')->where('id', $entry->id)->delete();
        } catch (QueryException $e) {
            app(ExceptionHandler::class)->report($e);
        }

        $this->assertTrue($this->refusals()->where('note', 'like', 'database refused: History cannot be deleted%')->exists());
    }

    private function refusals(): \Illuminate\Database\Query\Builder
    {
        return DB::table('action_logs')->where('action_type', 'change refused')->where('item_type', \App\Models\User::class);
    }

    private function requireTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The database triggers are MySQL only.');
        }
    }

    private function assertForbidden(callable $attempt): void
    {
        try {
            $attempt();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());

            return;
        }
        $this->fail('The attempt was not refused.');
    }

    private function assertRefused(callable $statement): void
    {
        try {
            $statement();
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);

            return;
        }
        $this->fail('The database accepted the statement.');
    }
}
