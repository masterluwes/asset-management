<?php

namespace Tests\Feature;

use App\Http\Requests\InvitePeopleRequest;
use App\Models\Company;
use App\Models\Group;
use App\Models\User;
use App\Notifications\HamsInviteNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HamsInviteManyTest extends TestCase
{
    private Company $property;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->property = Company::factory()->create(['property_code' => 'HBH', 'property_active' => 1]);
    }

    private function member(string $group, ?Company $company = null): User
    {
        $factory = $company ? User::factory()->forCompany($company) : User::factory()->withoutCompany();
        $user = $factory->create(['last_login' => now(), 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => $group], ['permissions' => '{}'])->id);

        return $user->fresh();
    }

    private function invited(string $email): ?User
    {
        return User::withoutGlobalScopes()->where('email', $email)->first();
    }

    /**
     * Read straight from the link table: a signed-in user only sees the properties they may open.
     *
     * @return list<int>
     */
    private function propertiesOf(string $email): array
    {
        return DB::table('company_user')->where('user_id', $this->invited($email)->id)->pluck('company_id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_a_property_admin_invites_several_people_at_once()
    {
        $this->actingAs($this->member('Property Admin', $this->property))->post(route('hams.users.store'), [
            'people' => [
                ['first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'role' => 'staff'],
                ['first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@harborhouse.test', 'role' => 'maintenance'],
                ['first_name' => 'Cai', 'email' => 'cai@harborhouse.test', 'role' => 'staff'],
            ],
            'permissions' => ['export_records'],
        ])->assertRedirect(route('hams.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', trans_choice('hams.invites_sent', 3, ['emails' => 'ana@harborhouse.test, ben@harborhouse.test, cai@harborhouse.test']));

        foreach (['ana' => 'staff', 'ben' => 'maintenance', 'cai' => 'staff'] as $name => $role) {
            $person = $this->invited("$name@harborhouse.test");
            $this->assertSame($role, $person->hamsRole());
            $this->assertSame([$this->property->id], $this->propertiesOf("$name@harborhouse.test"));
            // The ticked extra permission goes to everyone in the batch.
            $this->assertTrue($person->hasAccess('hams.export_records'));
            Notification::assertSentTo($person, HamsInviteNotification::class);
        }
    }

    public function test_good_rows_are_sent_and_rows_with_problems_come_back_with_the_reason()
    {
        User::factory()->create(['email' => 'taken@harborhouse.test']);

        $this->actingAs($this->member('Property Admin', $this->property))->from(route('hams.users.index'))->post(route('hams.users.store'), [
            'people' => [
                ['first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'role' => 'staff'],
                ['first_name' => 'Tom', 'email' => 'taken@harborhouse.test', 'role' => 'staff'],
                ['first_name' => '', 'email' => 'nameless@harborhouse.test', 'role' => 'staff'],
                ['first_name' => 'Ana again', 'email' => 'ANA@harborhouse.test', 'role' => 'staff'],
            ],
        ])->assertRedirect(route('hams.users.index'))
            ->assertSessionHas('success', trans_choice('hams.invites_sent', 1, ['emails' => 'ana@harborhouse.test']))
            ->assertSessionHasErrors([
                'people.1.email' => trans('hams.email_taken'),
                'people.2.first_name',
                'people.3.email' => trans('hams.email_twice', ['row' => 1]),
            ])
            ->assertSessionHas('error', fn (string $summary) => str_contains($summary, 'taken@harborhouse.test ('.trans('hams.email_taken').')')
                && str_contains($summary, 'nameless@harborhouse.test') && str_contains($summary, 'ana@harborhouse.test ('));

        $this->assertNotNull($this->invited('ana@harborhouse.test'));
        $this->assertNull($this->invited('nameless@harborhouse.test'));
        $this->assertSame(1, User::withoutGlobalScopes()->where('email', 'taken@harborhouse.test')->count());
        Notification::assertCount(1);

        // Only the people who were not invited stay on the form, each with the reason next to them.
        $this->get(route('hams.users.index'))
            ->assertOk()
            ->assertSee('value="taken@harborhouse.test"', false)
            ->assertSee('value="nameless@harborhouse.test"', false)
            ->assertDontSee('name="people[0][email]"', false)
            ->assertSee(trans('hams.email_twice', ['row' => 1]));
    }

    public function test_an_unexpected_failure_for_one_person_holds_back_only_that_person()
    {
        // Any error while making one account, not only a mail error, must not stop the rest of the batch.
        User::saving(function (User $user): void {
            if ($user->email === 'odd@harborhouse.test') {
                throw new \RuntimeException('Unexpected failure');
            }
        });

        $this->actingAs($this->member('Property Admin', $this->property))->post(route('hams.users.store'), ['people' => [
            ['first_name' => 'Odd', 'email' => 'odd@harborhouse.test', 'role' => 'staff'],
            ['first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'role' => 'staff'],
        ]])->assertRedirect(route('hams.users.index'))
            ->assertSessionHasErrors(['people.0.email' => trans('hams.invite_row_failed')])
            ->assertSessionHas('success', trans_choice('hams.invites_sent', 1, ['emails' => 'ana@harborhouse.test']));

        $this->assertNull($this->invited('odd@harborhouse.test'));
        $this->assertNotNull($this->invited('ana@harborhouse.test'));
    }

    public function test_a_super_admin_invites_property_admins_for_different_properties_at_once()
    {
        $other = Company::factory()->create(['property_code' => 'AEON', 'property_active' => 1]);

        $this->actingAs($this->member('Super Admin'))->post(route('hams.access.store'), [
            'people' => [
                ['first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'company_id' => $this->property->id],
                ['first_name' => 'Ben', 'email' => 'ben@aeon.test', 'company_id' => $other->id],
                ['first_name' => 'Cai', 'email' => 'cai@aeon.test'],
            ],
        ])->assertRedirect(route('hams.access.index'))
            ->assertSessionHasErrors(['people.2.company_id' => trans('hams.property_required')]);

        $this->assertSame([$this->property->id], $this->propertiesOf('ana@harborhouse.test'));
        $this->assertSame([$other->id], $this->propertiesOf('ben@aeon.test'));
        $this->assertSame('property', $this->invited('ben@aeon.test')->hamsRole());
        $this->assertNull($this->invited('cai@aeon.test'));
    }

    public function test_too_many_people_in_one_batch_sends_nothing()
    {
        $people = collect(range(1, InvitePeopleRequest::MAX_PEOPLE + 1))
            ->map(fn (int $number) => ['first_name' => 'Guest', 'email' => "guest$number@harborhouse.test", 'role' => 'staff'])->all();

        $this->actingAs($this->member('Property Admin', $this->property))->post(route('hams.users.store'), ['people' => $people])
            ->assertSessionHasErrors(['people' => trans('hams.too_many_people', ['max' => InvitePeopleRequest::MAX_PEOPLE])]);

        $this->assertNull($this->invited('guest1@harborhouse.test'));
        Notification::assertNothingSent();
    }

    public function test_a_super_admin_row_in_a_batch_is_refused_for_everyone_but_the_break_glass_account()
    {
        $this->actingAs($this->member('Super Admin'))->post(route('hams.access.store'), [
            'people' => [
                ['first_name' => 'Ana', 'email' => 'ana@harborhouse.test', 'company_id' => $this->property->id],
                ['first_name' => 'Eve', 'email' => 'eve@hams.test', 'role' => 'system'],
            ],
        ])->assertForbidden();

        $this->assertNull($this->invited('ana@harborhouse.test'));
        $this->assertNull($this->invited('eve@hams.test'));
    }

    public function test_the_invite_forms_show_one_row_to_start()
    {
        $this->actingAs($this->member('Property Admin', $this->property))->get(route('hams.users.index'))
            ->assertOk()
            ->assertSee('name="people[0][email]"', false)
            ->assertDontSee('name="people[1][email]"', false)
            ->assertSee(trans('hams.add_person'));

        $this->actingAs($this->member('Super Admin'))->get(route('hams.access.index'))
            ->assertOk()
            ->assertSee('name="people[0][company_id]"', false)
            ->assertSee(trans('hams.add_person'));
    }
}
