<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

/** TI2-33: "Checklist opened" in History shows the role the person had when they opened it. */
class HamsChecklistRoleTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
    }

    private function checklistRole(int $checklist): string
    {
        $this->member($this->property, 'Property Admin', 'Pia');

        return $this->get(route('hams.history.index', ['action' => 'checklist opened']))->assertOk()->viewData('rows')
            ->firstWhere('id', 'checklist-'.$checklist)['role'];
    }

    public function test_opening_a_checklist_saves_the_role_and_history_shows_it()
    {
        $room = $this->room('301');
        $this->asset($room, 'TV-1');
        $this->member($this->property, 'Staff', 'Ben');
        $this->open($room);
        $checklist = (int) DB::table('hams_room_checklists')->latest('id')->value('id');

        $this->assertSame('staff', DB::table('hams_room_checklists')->where('id', $checklist)->value('opened_by_role'));
        $this->assertSame('Staff', $this->checklistRole($checklist));
    }

    public function test_an_older_checklist_takes_the_role_from_its_inspection_or_says_not_recorded()
    {
        $room = $this->room('301');
        $tv = $this->asset($room, 'TV-1');
        $staff = $this->member($this->property, 'Staff', 'Ben');
        $this->open($room);
        $inspected = (int) DB::table('hams_room_checklists')->latest('id')->value('id');
        $this->post(route('hams.inspections.submit', $inspected), ['results' => [$tv => 'working']]);
        $this->open($room);
        $leftOpen = (int) DB::table('hams_room_checklists')->latest('id')->value('id');
        // Checklists opened before the role was saved.
        DB::table('hams_room_checklists')->whereIn('id', [$inspected, $leftOpen])->update(['opened_by_role' => null]);

        $this->assertSame('Staff', $this->checklistRole($inspected));
        $this->assertSame(trans('hams.history.role_not_recorded'), $this->checklistRole($leftOpen));
        $this->assertSame($staff->id, (int) DB::table('hams_room_checklists')->where('id', $inspected)->value('opened_by'));
    }
}
