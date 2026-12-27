<?php

namespace Tests\Feature;

use App\Helpers\HamsPhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsHamsRooms;
use Tests\TestCase;

class HamsPhotoTest extends TestCase
{
    use BuildsHamsRooms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHamsRooms();
        Storage::fake(config('filesystems.default'));
        Storage::fake('public');
    }

    public function test_photo_of_a_problem_opens_for_its_own_property_only()
    {
        $asset = $this->asset($this->room('301'), 'A1');
        $this->member($this->property);
        $this->post(route('hams.assets.report', $asset), ['problem' => 'Broken', 'photo' => UploadedFile::fake()->image('p.jpg')])->assertSessionHasNoErrors();
        $url = HamsPhotos::problemUrl(DB::table('hams_repairs')->value('photo'));

        $this->get(route('hams.assets.show', $asset))->assertSee($url, false);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->member($this->property, 'Maintenance Personnel');
        $this->get($url)->assertOk();
        $this->member($this->property('CEB'), 'Property Admin');
        $this->get($url)->assertNotFound();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_photo_name_cannot_reach_another_folder()
    {
        $this->member($this->property);
        Storage::put('private_uploads/hams-problems/999/'.str_repeat('a', 40).'.jpg', 'x');

        foreach (['..%2F999%2F'.str_repeat('a', 40).'.jpg', '../999/'.str_repeat('a', 40).'.jpg', str_repeat('a', 40).'.php', str_repeat('a', 40).'.jpg'] as $name) {
            $this->get('/asset-registry/problem-photos/'.$name)->assertNotFound();
        }
    }

    public function test_saved_photo_is_upright_and_holds_nothing_hidden()
    {
        // A sideways photo with a place written in its details, like a phone makes.
        $canvas = imagecreatetruecolor(40, 20);
        ob_start();
        imagejpeg($canvas);
        $picture = ob_get_clean();
        $details = "Exif\0\0MM\0*\0\0\0\x08\0\x02".pack('nnNnn', 0x0112, 3, 1, 6, 0).pack('nnNN', 0x010E, 2, 15, 38)."\0\0\0\0GPS 14.5, 121.0\0";
        $path = tempnam(sys_get_temp_dir(), 'hams');
        file_put_contents($path, substr($picture, 0, 2)."\xFF\xE1".pack('n', strlen($details) + 2).$details.substr($picture, 2));

        $clean = HamsPhotos::clean(new UploadedFile($path, 'p.jpg', 'image/jpeg', null, true));
        unlink($path);

        $this->assertStringNotContainsString('GPS 14.5', $clean);
        $this->assertSame([20, 40], array_slice(getimagesizefromstring($clean), 0, 2));
    }

    public function test_full_size_phone_photo_is_saved_smaller_and_a_larger_one_is_refused_without_an_error_page()
    {
        $asset = $this->asset($this->room('301'), 'A1');
        $this->member($this->property);
        $send = fn (int $width, int $height) => $this->post(route('hams.assets.report', $asset), ['problem' => 'Broken', 'photo' => UploadedFile::fake()->image('p.jpg', $width, $height)]);

        $send(4400, 3300)->assertSessionHasErrors(['photo' => trans('hams/assets.photo_invalid')]);
        $this->assertSame(0, DB::table('hams_repairs')->count());

        $send(4032, 3024)->assertSessionHasNoErrors();
        $saved = Storage::get(HamsPhotos::problemPath($this->property, DB::table('hams_repairs')->value('photo')));
        $this->assertSame([2000, 1500], array_slice(getimagesizefromstring($saved), 0, 2));
    }

    public function test_file_that_only_starts_like_a_photo_is_refused()
    {
        $asset = $this->asset($this->room('301'), 'A1');
        $this->member($this->property);
        $path = tempnam(sys_get_temp_dir(), 'hams');
        file_put_contents($path, "\x89PNG\r\n\x1a\n\0\0\0\rIHDR".pack('NN', 60000, 60000)."\x08\x02\0\0\0<?php echo 1;");

        $this->post(route('hams.assets.report', $asset), ['problem' => 'Broken', 'photo' => new UploadedFile($path, 'p.png', 'image/png', null, true)])->assertSessionHasErrors('photo');
        unlink($path);

        $this->assertSame(0, DB::table('hams_repairs')->count());
        $this->assertSame([], Storage::allFiles());
    }
}
