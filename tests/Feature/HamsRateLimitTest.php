<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

class HamsRateLimitTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
    }

    public function test_every_hams_address_is_limited()
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'hams.') && ! in_array('throttle:hams', $route->gatherMiddleware(), true))
            ->map->getName()->values()->all();

        $this->assertSame([], $open);
    }

    public function test_saving_too_fast_stops_only_that_person_and_only_saving()
    {
        $this->member($this->property, 'Property Admin');
        foreach (range(1, 120) as $try) {
            $this->post(route('hams.assets.back', 1));
        }

        $this->post(route('hams.assets.back', 1))->assertTooManyRequests();
        $this->get(route('hams.assets.index'))->assertOk();
        $this->member($this->property, 'Property Admin', 'Ben');
        $this->assertNotSame(429, $this->post(route('hams.assets.back', 1))->getStatusCode());
    }

    public function test_invitations_have_their_own_lower_limit()
    {
        $this->member($this->property, 'Property Admin');
        foreach (range(1, 30) as $try) {
            $this->post(route('hams.users.store'));
        }

        $this->post(route('hams.users.store'))->assertTooManyRequests();
        $this->assertNotSame(429, $this->post(route('hams.assets.back', 1))->getStatusCode());
    }

    public function test_photos_do_not_use_up_the_limit_for_files_and_reports()
    {
        Storage::fake(config('filesystems.default'));
        $asset = $this->asset($this->room('301'), 'A1');
        $this->member($this->property);
        foreach (range(1, 31) as $try) {
            $this->post(route('hams.inspections.photo', [1, $asset]))->assertNotFound();
        }

        $this->post(route('hams.assets.files.store', $asset), ['file' => [UploadedFile::fake()->image('p.jpg')]])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('hams.assets.report', $asset), ['problem' => 'Broken'])->assertSessionHasNoErrors()->assertRedirect();
    }
}
