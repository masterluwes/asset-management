<?php

namespace Tests\Feature;

use App\Helpers\HamsRepairs;
use App\Models\Statuslabel;
use App\Models\User;
use App\Notifications\HamsRepairAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

/** Alerts between Staff and Maintenance: who gets which, by the bell and by e-mail (TI2-45). */
class HamsRepairAlertTest extends TestCase
{
    use BuildsHamsRooms;

    private int $room;

    private int $tv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
        Statuslabel::factory()->create(['name' => 'For maintenance', 'deployable' => 0, 'pending' => 0, 'archived' => 0]);
        $this->room = $this->room('301');
        $this->tv = $this->asset($this->room, 'TV-1');
    }

    /** @return array<int, string> kinds of the alerts a person has, oldest first */
    private function alerts(User $user): array
    {
        return $user->notifications()->get()->sortBy('created_at')->map(fn ($alert) => $alert->data['kind'])->values()->all();
    }

    private function report(string $problem = 'No sound'): void
    {
        $this->post(route('hams.assets.report', $this->tv), ['problem' => $problem])->assertSessionHasNoErrors();
    }

    /** @param  array<int, string>  $results  asset id => result */
    private function inspect(array $results): void
    {
        $this->open($this->room);
        $this->post(route('hams.inspections.submit', (int) DB::table('hams_room_checklists')->max('id')), ['results' => $results])->assertSessionHasNoErrors();
    }

    public function test_a_reported_problem_reaches_active_maintenance_of_that_property_only(): void
    {
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $revoked = $this->member($this->property, 'Maintenance Personnel', 'Old');
        $revoked->forceFill(['activated' => 0])->save();
        $elsewhere = $this->member($this->property('CEB'), 'Maintenance Personnel', 'Cara');
        $admin = $this->member($this->property, 'Property Admin', 'Mara');
        $staff = $this->member($this->property, 'Staff', 'Ana');

        $this->report();

        $this->assertSame([['reported'], [], [], [], []], array_map($this->alerts(...), [$maintenance, $revoked, $elsewhere, $admin, $staff]));
        $this->actingAs($maintenance)->get(route('hams.alerts'))->assertOk()
            ->assertSee(['Room 301', 'No sound', 'href="'.route('hams.assets.show', $this->tv).'"'], false);
    }

    public function test_the_steps_alert_the_other_side(): void
    {
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $staff = $this->member($this->property, 'Staff', 'Ana');
        $this->report();
        $this->travel(1)->minutes();
        $this->actingAs($maintenance);
        $this->post(route('hams.assets.start', $this->tv));
        $this->post(route('hams.assets.fixed', $this->tv), ['note' => 'New cable']);
        // A second tap sends nothing more.
        $this->post(route('hams.assets.fixed', $this->tv));
        $this->assertSame(['fixed'], $this->alerts($staff));
        $this->travel(1)->minutes();
        $this->actingAs($staff)->get(route('hams.alerts'))->assertSee(['Room 301', 'New cable']);
        $this->post(route('hams.assets.reopen', $this->tv), ['note' => 'Still no sound']);

        $this->assertSame(['reported', 'reopened'], $this->alerts($maintenance));
    }

    public function test_an_inspection_sends_one_alert_for_its_new_defects(): void
    {
        [$lamp, $fan, $lost] = [$this->asset($this->room, 'LMP-1'), $this->asset($this->room, 'FAN-1'), $this->asset($this->room, 'RMT-1')];
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $this->member($this->property, 'Staff', 'Ana');

        $this->inspect([$this->tv => 'defective', $lamp => 'defective', $fan => 'working', $lost => 'missing']);
        $this->assertSame([2], $maintenance->notifications()->get()->map(fn ($alert) => $alert->data['count'])->all());
        $this->actingAs($maintenance)->get(route('hams.alerts'))->assertSee('2 problems');

        // The next round finds the same two and one more.
        $this->travel(1)->minutes();
        $this->member($this->property, 'Staff', 'Ana');
        $this->inspect([$this->tv => 'defective', $lamp => 'defective', $fan => 'defective', $lost => 'missing']);
        $this->assertEqualsCanonicalizing([2, 1], $maintenance->notifications()->get()->map(fn ($alert) => $alert->data['count'])->all());
    }

    public function test_an_inspection_after_a_repair_is_the_check_of_it(): void
    {
        $lamp = $this->asset($this->room, 'LMP-1');
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $staff = $this->member($this->property, 'Staff', 'Ana');
        foreach ([$this->tv, $lamp] as $asset) {
            $this->post(route('hams.assets.report', $asset), ['problem' => 'Broken']);
        }
        $this->actingAs($maintenance);
        foreach ([$this->tv, $lamp] as $asset) {
            $this->post(route('hams.assets.fixed', $asset))->assertSessionHasNoErrors();
        }
        $this->travel(1)->minutes();
        $this->actingAs($staff);
        $this->inspect([$this->tv => 'working', $lamp => 'defective']);

        $this->assertNotNull(DB::table('hams_repairs')->where('asset_id', $this->tv)->value('closed_at'));
        $this->assertSame(1, (int) DB::table('assets')->join('status_labels', 'status_labels.id', '=', 'assets.status_id')->where('assets.id', $this->tv)->value('deployable'));
        $again = DB::table('hams_repairs')->where('asset_id', $lamp)->first();
        $this->assertSame([null, null], [$again->fixed_at, $again->closed_at]);
        $this->assertSame(['reported', 'reported', 'reopened'], $this->alerts($maintenance));
    }

    public function test_correcting_an_inspection_does_not_bring_back_what_was_repaired_since(): void
    {
        $lost = $this->asset($this->room, 'RMT-1');
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $staff = $this->member($this->property, 'Staff', 'Ana');
        $this->inspect([$this->tv => 'defective', $lost => 'missing']);
        $this->travel(5)->minutes();
        $this->actingAs($maintenance)->post(route('hams.assets.fixed', $this->tv));
        $this->travel(5)->minutes();
        $this->actingAs($staff)->post(route('hams.assets.back', $this->tv))->assertSessionHasNoErrors();

        // Corrected, and then the correction corrected again.
        foreach (['working', 'missing'] as $result) {
            $this->travel(5)->minutes();
            $this->post(route('hams.inspections.correct', (int) DB::table('hams_inspections')->max('id')))->assertRedirect();
            $this->post(route('hams.inspections.submit', (int) DB::table('hams_room_checklists')->max('id')), ['results' => [$this->tv => 'defective', $lost => $result]])->assertSessionHasNoErrors();
            $this->get(route('hams.assets.rooms', ['state' => 'send']))->assertOk()->assertDontSee('TV-1');
        }

        $this->assertSame(3, DB::table('hams_inspections')->count());
        $this->assertSame(['reported'], $this->alerts($maintenance));
    }

    public function test_a_repair_returned_while_the_inspection_was_saved_is_not_returned_twice(): void
    {
        $this->member($this->property, 'Staff', 'Ana');
        $this->report();
        $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $this->post(route('hams.assets.fixed', $this->tv));
        $this->travel(1)->minutes();
        $this->member($this->property, 'Staff', 'Ana');
        // Someone else returns it just after this inspection saw it as fixed.
        DB::listen(function ($query) {
            if (str_starts_with(str_replace(['"', '`'], '', $query->sql), 'select * from assets') && DB::table('hams_repairs')->whereNotNull('fixed_at')->exists()) {
                DB::table('hams_repairs')->update(['fixed_at' => null]);
            }
        });

        $this->assertSame([], DB::transaction(fn () => HamsRepairs::checkedByInspection($this->property, [$this->tv => 'defective'], now()->toDateTimeString())));
        $this->assertNull(DB::table('hams_asset_history')->where('action', 'repair_reopened')->first());
    }

    public function test_a_property_admin_without_staff_is_told_how_to_check_the_repair(): void
    {
        $admin = $this->member($this->property, 'Property Admin', 'Mara');
        $this->report();
        $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $this->post(route('hams.assets.fixed', $this->tv))->assertSessionHasNoErrors();
        $this->travel(1)->minutes();

        $this->actingAs($admin)->get(route('hams.alerts'))->assertSee('Inspect the room to check the repair')->assertDontSee('Please check it');
        $this->inspect([$this->tv => 'working']);
        $this->assertNotNull(DB::table('hams_repairs')->value('closed_at'));
    }

    public function test_without_maintenance_accounts_the_property_admin_gets_it(): void
    {
        $admin = $this->member($this->property, 'Property Admin', 'Mara');
        $this->member($this->property, 'Staff', 'Ana');
        $this->report();

        $this->assertSame(['reported'], $this->alerts($admin));
        $this->actingAs($admin)->get(route('hams.alerts'))->assertSee('Add a Maintenance account');
    }

    public function test_the_bell_counts_new_alerts_until_they_are_opened_and_hides_those_of_a_former_property(): void
    {
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $this->member($this->property, 'Staff', 'Ana');
        $this->report();

        $this->actingAs($maintenance)->get(route('hams.workspace'))->assertSee('Alerts, 1 new');
        $this->get(route('hams.alerts'))->assertSee('No sound');
        $this->get(route('hams.workspace'))->assertDontSee('Alerts, 1 new');

        $maintenance->companies()->sync([$this->property('CEB')]);
        $this->actingAs($maintenance->fresh())->get(route('hams.alerts'))->assertOk()->assertDontSee('No sound');
    }

    public function test_maintenance_gets_an_email_for_a_new_problem_and_staff_only_the_bell(): void
    {
        Notification::fake();
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        $staff = $this->member($this->property, 'Staff', 'Ana');
        $this->report();
        $this->actingAs($maintenance)->post(route('hams.assets.fixed', $this->tv));

        Notification::assertSentTo($maintenance, HamsRepairAlert::class, fn ($alert, $channels) => $channels === ['mail']
            && str_contains($alert->toMail()->subject, 'Room 301') && $alert->toMail()->actionUrl === route('hams.assets.show', $this->tv));
        Notification::assertNotSentTo($staff, HamsRepairAlert::class, fn ($alert, $channels) => in_array('mail', $channels, true));
    }

    public function test_a_mail_server_that_is_down_does_not_stop_the_report(): void
    {
        $maintenance = $this->member($this->property, 'Maintenance Personnel', 'Ben');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        Mail::purge();
        $this->member($this->property, 'Staff', 'Ana');
        $this->report();

        $this->assertSame(['reported'], $this->alerts($maintenance));
    }

    public function test_a_super_admin_has_no_alerts_page(): void
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => '{}']);
        $user->groups()->attach(\App\Models\Group::firstOrCreate(['name' => 'Super Admin'], ['permissions' => '{}']));
        $this->actingAs($user)->get(route('hams.alerts'))->assertForbidden();
    }
}
