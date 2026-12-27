<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

class HamsInspectionSubmitTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
    }

    private function openedChecklist(int $room): int
    {
        $this->open($room);

        return (int) DB::table('hams_room_checklists')->latest('id')->value('id');
    }

    private function submit(int $checklist, array $payload): TestResponse
    {
        return $this->post(route('hams.inspections.submit', $checklist), $payload);
    }

    public function test_staff_submit_saves_every_result_with_the_server_inspector_time_and_asset_snapshot(): void
    {
        $this->freezeSecond();
        $inspector = $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $minibar = $this->asset($room, 'MB-1', ['model_id' => $this->minibar]);
        $checklist = $this->openedChecklist($room);

        $this->submit($checklist, [
            'results' => [$tv => 'working', $minibar => 'defective'],
            'notes' => [$minibar => 'Door does not close'],
            // Sent by a tampered phone; the server must ignore them.
            'inspector_id' => 999, 'submitted_at' => '2020-01-01 00:00:00',
        ])->assertRedirect(route('hams.inspections.index', ['floor' => $this->floor, 'after' => $room]));

        $inspection = DB::table('hams_inspections')->sole();
        $this->assertSame($inspector->id, (int) $inspection->inspector_id);
        $this->assertSame('Ana Cruz', $inspection->inspector_name);
        $this->assertSame('staff', $inspection->inspector_role);
        $this->assertSame(now()->toDateTimeString(), $inspection->submitted_at);
        $this->assertDatabaseHas('hams_inspection_results', ['inspection_id' => $inspection->id, 'asset_id' => $tv,
            'result' => 'working', 'note' => null, 'asset_tag' => 'TV-1', 'model_name' => 'Samsung 43"', 'room_number' => '301', 'floor_name' => 'Floor 3']);
        $this->assertDatabaseHas('hams_inspection_results', ['asset_id' => $minibar, 'result' => 'defective',
            'note' => 'Door does not close', 'model_name' => 'Dometic Mini']);
    }

    public function test_submit_is_refused_while_any_asset_has_no_result_and_nothing_is_saved(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $missingResult = $this->asset($room, 'TV-2');
        $checklist = $this->openedChecklist($room);

        $this->submit($checklist, ['results' => [$tv => 'working']])->assertSessionHasErrors("results.$missingResult")
            ->assertSessionMissing('success');

        $this->assertDatabaseCount('hams_inspections', 0);
        $this->assertDatabaseCount('hams_inspection_results', 0);
    }

    public function test_only_working_defective_or_missing_are_accepted(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');

        $this->submit($this->openedChecklist($room), ['results' => [$tv => 'n/a']])->assertSessionHasErrors("results.$tv");
        $this->assertDatabaseCount('hams_inspections', 0);
    }

    public function test_a_note_sent_as_a_list_is_refused_and_the_checklist_still_opens(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $checklist = $this->openedChecklist($room);

        $this->from(route('hams.inspections.checklist', $checklist))
            ->submit($checklist, ['results' => [$tv => 'working'], 'notes' => [$tv => ['a', 'b']]])
            ->assertSessionHasErrors("notes.$tv");
        $this->get(route('hams.inspections.checklist', $checklist))->assertOk();
        $this->assertDatabaseCount('hams_inspections', 0);
    }

    public function test_an_asset_found_working_no_longer_waits_for_the_repair_reported_before(): void
    {
        $room = $this->room('301');
        [$tv, $broken] = [$this->asset($room, 'TV-1'), $this->asset($room, 'TV-2')];
        $this->member($this->property);
        foreach ([$tv, $broken] as $asset) {
            $this->post(route('hams.assets.report', $asset), ['problem' => 'No sound'])->assertSessionHasNoErrors();
        }
        $this->travel(1)->minutes();
        $checklist = $this->openedChecklist($room);
        $this->get(route('hams.inspections.checklist', $checklist))->assertSee('Problem reported: No sound')->assertDontSee('hams/room-classes.');
        $this->submit($checklist, ['results' => [$tv => 'working', $broken => 'defective']])->assertSessionHasNoErrors();

        $this->assertNotNull(DB::table('hams_repairs')->where('asset_id', $tv)->value('closed_at'));
        $this->assertNull(DB::table('hams_repairs')->where('asset_id', $broken)->value('closed_at'));
        $this->member($this->property, 'Property Admin');
        $this->get(route('hams.assets.history', $tv))->assertSee(trans('hams/repairs.found_working'));
    }

    public function test_an_inspection_leaves_a_problem_its_checklist_did_not_show_open(): void
    {
        $tv = $this->asset($room = $this->room('301'), 'TV-1');
        $this->member($this->property);
        $report = fn () => $this->post(route('hams.assets.report', $tv), ['problem' => 'No sound'])->assertSessionHasNoErrors();
        $open = fn () => DB::table('hams_repairs')->where('asset_id', $tv)->whereNull('closed_at')->count();

        // Reported while the checklist was already open.
        $checklist = $this->openedChecklist($room);
        $this->travel(5)->minutes();
        $report();
        $this->submit($checklist, ['results' => [$tv => 'working']])->assertSessionHasNoErrors();
        $this->assertSame(1, $open());

        // Correcting that inspection later says nothing about the report either.
        $this->travel(5)->minutes();
        $this->post(route('hams.inspections.correct', DB::table('hams_inspections')->value('id')))->assertRedirect();
        $this->submit((int) DB::table('hams_room_checklists')->max('id'), ['results' => [$tv => 'working']])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('hams_inspections')->count());
        $this->assertSame(1, $open());
    }

    public function test_an_expired_session_leads_back_to_the_same_checklist(): void
    {
        config(['app.debug' => false]);
        $this->member($this->property);
        $this->asset($room = $this->room('301'), 'TV-1');
        $address = route('hams.inspections.checklist', $this->openedChecklist($room));
        $this->app->bind(\App\Http\Controllers\HamsInspectionController::class, fn () => throw new \Illuminate\Session\TokenMismatchException);

        $this->from($address)->post($address, [])->assertStatus(419)->assertSee('href="'.$address.'"', false);
    }

    public function test_a_repeated_submit_never_saves_a_second_copy(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $checklist = $this->openedChecklist($room);

        $this->submit($checklist, ['results' => [$tv => 'working']])->assertRedirect();
        $this->submit($checklist, ['results' => [$tv => 'missing']])->assertRedirect();

        $this->assertDatabaseCount('hams_inspections', 1);
        $this->assertDatabaseHas('hams_inspection_results', ['asset_id' => $tv, 'result' => 'working']);
        $this->assertDatabaseCount('hams_inspection_results', 1);
    }

    public function test_a_room_that_changed_after_opening_stops_the_submit_and_keeps_the_entered_results(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $movedAway = $this->asset($room, 'TV-2');
        $checklist = $this->openedChecklist($room);
        $this->asset($room, 'TV-3');
        DB::table('assets')->where('id', $movedAway)->update(['location_id' => $this->room('302')]);

        $response = $this->submit($checklist, ['results' => [$tv => 'defective', $movedAway => 'working'], 'notes' => [$tv => 'Cracked']]);

        $fresh = (int) DB::table('hams_room_checklists')->latest('id')->value('id');
        $this->assertNotSame($checklist, $fresh);
        $response->assertRedirect(route('hams.inspections.checklist', $fresh))
            ->assertSessionHas('roomChanged', ['added' => ['TV-3'], 'removed' => ['TV-2']])
            ->assertSessionHasInput("results.$tv", 'defective')
            ->assertSessionHasInput("notes.$tv", 'Cracked')
            ->assertSessionMissing('success');
        $this->assertDatabaseCount('hams_inspections', 0);
    }

    public function test_the_draft_on_a_shared_phone_belongs_to_one_user(): void
    {
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $keys = [];
        foreach (['Ana', 'Ben'] as $name) {
            $user = $this->member($this->property, 'Staff', $name);
            $checklist = $this->openedChecklist($room);
            $keys[$name] = 'hams-inspection-user-'.$user->id.'-room-'.$room;

            $this->get(route('hams.inspections.checklist', $checklist))->assertOk()->assertSee('data-draft-key="'.$keys[$name].'"', false);
            // Sending the inspection clears this user's own draft, not the other one's.
            $this->submit($checklist, ['results' => [$tv => 'working']])->assertSessionHas('clearDraft', $keys[$name]);
        }
        $this->assertNotSame($keys['Ana'], $keys['Ben']);
    }

    public function test_an_empty_room_has_nothing_to_submit(): void
    {
        $this->member($this->property);

        $this->submit($this->openedChecklist($this->room('301')), [])->assertSessionHasErrors('results');
        $this->assertDatabaseCount('hams_inspections', 0);
    }

    public function test_a_submitted_room_is_no_longer_due_and_shows_when_it_was_inspected(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $this->submit($this->openedChecklist($room), ['results' => [$tv => 'working']]);

        $picked = $this->get(route('hams.inspections.index', ['floor' => $this->floor]))->viewData('rooms')->first();

        $this->assertFalse($picked->due);
        $this->assertTrue($picked->last_inspected_at->isToday());
    }

    public function test_each_floor_shows_how_many_of_its_rooms_are_due(): void
    {
        $this->member($this->property);
        $done = $this->room('301');
        $tv = $this->asset($done, 'TV-1');
        $this->furnishedRoom('302');
        $fourth = $this->floor($this->property, '4');
        $this->furnishedRoom('401', floor: $fourth);
        $this->furnishedRoom('402', floor: $fourth);
        $this->submit($this->openedChecklist($done), ['results' => [$tv => 'working']]);

        $page = $this->get(route('hams.inspections.index'))->assertOk()->assertSee('1 due')->assertSee('2 due');
        $this->assertEquals([$this->floor => 1, $fourth => 2], $page->viewData('dueByFloor')->all());
    }

    public function test_each_asset_shows_its_latest_condition_and_flags_defective_or_missing_for_a_defect_report(): void
    {
        $this->member($this->property, 'Property Admin');
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $minibar = $this->asset($room, 'MB-1', ['model_id' => $this->minibar]);
        $this->submit($this->openedChecklist($room), ['results' => [$tv => 'defective', $minibar => 'working']]);
        $this->submit($this->openedChecklist($room), ['results' => [$tv => 'working', $minibar => 'missing']]);

        $this->get(route('hams.assets.index'))->assertOk()
            ->assertSeeInOrder(['MB-1', 'data-tone="missing">Missing<', 'TV-1', '>In use<'], false);
        $this->followingRedirects()->open($room)
            ->assertSeeInOrder(['MB-1', 'Last inspection: Missing', 'TV-1', 'Last inspection: Working']);
    }

    public function test_the_next_inspector_sees_what_the_last_one_found_but_must_still_choose(): void
    {
        $this->member($this->property, 'Staff', 'Ana');
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $this->followingRedirects()->open($room)->assertSee('Never inspected')->assertDontSee('Last inspection:');
        $this->submit($this->openedChecklist($room), ['results' => [$tv => 'defective'], 'notes' => [$tv => 'No signal']]);
        $inspector = DB::table('hams_inspections')->value('inspector_name');

        $this->member($this->property, 'Staff', 'Ben');
        $page = $this->followingRedirects()->open($room)
            ->assertSeeInOrder(['TV-1', 'Last inspection: Defective', 'by '.$inspector, 'Note: No signal'])
            ->assertDontSee('Never inspected');
        // None is chosen, so an old result is never submitted unchecked.
        $page->assertDontSee('" checked', false);
        $this->submit($this->openedChecklist($room), ['results' => []])->assertSessionHasErrors('results.'.$tv);
    }

    public function test_a_checklist_of_another_user_or_role_cannot_be_submitted(): void
    {
        $this->member($this->property, 'Staff', 'Ben');
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $checklist = $this->openedChecklist($room);

        $this->member($this->property, 'Staff', 'Ana');
        $this->submit($checklist, ['results' => [$tv => 'working']])->assertNotFound();

        $this->member($this->property, 'Maintenance Personnel');
        $this->submit($checklist, ['results' => [$tv => 'working']])->assertForbidden();

        $this->assertDatabaseCount('hams_inspections', 0);
    }

    public function test_a_user_of_another_property_cannot_view_or_submit_the_checklist(): void
    {
        $this->member($this->property, 'Staff', 'Ben');
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $checklist = $this->openedChecklist($room);

        $this->member($this->property('CEB'));

        $this->get(route('hams.inspections.checklist', $checklist))->assertNotFound();
        $this->submit($checklist, ['results' => [$tv => 'working']])->assertNotFound();
        $this->assertDatabaseCount('hams_inspections', 0);
    }

    public function test_a_room_set_out_of_service_after_opening_cannot_be_inspected(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $checklist = $this->openedChecklist($room);

        DB::table('locations')->where('id', $room)->update(['hams_out_of_service' => true]);
        $this->get(route('hams.inspections.checklist', $checklist))->assertNotFound();
        $this->submit($checklist, ['results' => [$tv => 'working']])->assertNotFound();
        $this->assertDatabaseCount('hams_inspections', 0);
    }

    public function test_a_submitted_checklist_is_read_only(): void
    {
        $this->member($this->property);
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $checklist = $this->openedChecklist($room);
        $this->submit($checklist, ['results' => [$tv => 'working']]);

        $this->get(route('hams.inspections.checklist', $checklist))->assertRedirect(route('hams.inspections.index', ['floor' => $this->floor]));
    }
}
