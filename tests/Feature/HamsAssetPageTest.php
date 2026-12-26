<?php

namespace Tests\Feature;

use App\Helpers\Helper;
use App\Http\Controllers\HamsAssetRecordController;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Group;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TI2-185: the asset page like Snipe-IT's Info tab, its QR code and label, and the History and Files tabs.
 */
class HamsAssetPageTest extends TestCase
{
    private int $property;

    private int $asset;

    private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $model = AssetModel::factory()->create(['name' => 'Hotel TV',
            'manufacturer_id' => Manufacturer::factory()->create(['name' => 'Samsung', 'support_url' => 'https://support.example.test'])->id,
            'category_id' => Category::factory()->create(['name' => 'Television', 'category_type' => 'asset'])->id]);
        $inUse = Statuslabel::factory()->readyToDeploy()->create(['name' => 'In use'])->id;
        $this->supplier = Supplier::factory()->create(['name' => 'Abenson'])->id;
        $this->property = DB::table('companies')->insertGetId(['name' => 'Hotel MNL-01', 'property_code' => 'MNL-01', 'created_at' => now()]);
        $floor = DB::table('locations')->insertGetId(['name' => '3', 'company_id' => $this->property, 'hams_type' => 'floor']);
        $room = DB::table('locations')->insertGetId(['name' => '301', 'company_id' => $this->property, 'parent_id' => $floor,
            'hams_type' => 'room', 'hams_room_number' => '301', 'hams_room_key' => '301']);
        $this->asset = DB::table('assets')->insertGetId(['asset_tag' => 'MNL-01-00001', 'company_id' => $this->property,
            'location_id' => $room, 'rtd_location_id' => $room, 'model_id' => $model->id, 'status_id' => $inUse,
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
        $this->settings->set(['label2_2d_type' => 'QRCODE']);
    }

    private function member(string $role = 'Property Admin', string $permissions = '{}', ?int $property = null): User
    {
        $user = User::factory()->withoutCompany()->create(['permissions' => $permissions]);
        $user->groups()->attach(Group::where('name', $role)->first() ?? Group::factory()->create(['name' => $role, 'permissions' => '{}']));
        $user->companies()->attach($property ?? $this->property);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    public function test_page_renders()
    {
        $this->member();
        $this->get("/asset-registry/$this->asset")->assertOk()
            ->assertSee('Hotel MNL-01')->assertSee('Samsung')->assertSee('https://support.example.test')
            ->assertSee('Purchase date')->assertSee('details missing:')->assertSee('Add them')->assertSee('All details')->assertDontSee('Not recorded')->assertSee('No photo yet')
            ->assertSee(route('hams.assets.qr', $this->asset))->assertSee('Print label')
            ->assertSee('Details')->assertSee('History')->assertSee('Condition')->assertSee('Files');
        $this->get("/asset-registry/$this->asset/history")->assertOk()->assertSee('No history recorded yet.');
        $this->get("/asset-registry/$this->asset/files")->assertOk()->assertSee('No files yet')->assertSee('Add files');
        $this->get("/asset-registry/$this->asset/qr")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("/asset-registry/$this->asset/label")->assertOk()->assertSee('MNL-01-00001');
    }

    public function test_the_printed_label_shows_the_tag_as_text_without_changing_the_label_settings()
    {
        $this->settings->set(['label2_fields' => 'Serial=serial;']);
        $this->member();
        // The action itself, because rendering it would print the PDF into the test output.
        request()->attributes->set('hamsCompanyIds', [$this->property]);
        $fields = fn () => app(HamsAssetRecordController::class)->label($this->asset)->getData()['settings']->label2_fields;

        $this->assertSame('Tag=asset_tag;Serial=serial;', $fields());
        $this->assertDatabaseHas('settings', ['label2_fields' => 'Serial=serial;']);
        // An administrator who already prints the tag gets it once.
        $this->settings->set(['label2_fields' => 'Asset=asset_tag;Serial=serial;']);
        $this->assertSame('Asset=asset_tag;Serial=serial;', $fields());
    }

    public function test_costs_are_labelled_in_philippine_pesos()
    {
        $this->settings->set(['default_currency' => 'USD']);
        (require database_path('migrations/2026_12_26_090637_set_hams_currency_to_philippine_peso.php'))->up();
        $this->assertDatabaseHas('settings', ['default_currency' => 'PHP']);

        // A currency an administrator chose is kept.
        $this->settings->set(['default_currency' => 'EUR']);
        (require database_path('migrations/2026_12_26_090637_set_hams_currency_to_philippine_peso.php'))->up();
        $this->assertDatabaseHas('settings', ['default_currency' => 'EUR']);
    }

    public function test_a_photo_whose_file_is_missing_shows_no_photo_instead_of_a_broken_image()
    {
        DB::table('models')->where('id', DB::table('assets')->where('id', $this->asset)->value('model_id'))->update(['image' => 'gone.jpg']);
        $this->member();
        $this->get("/asset-registry/$this->asset")->assertOk()->assertSee('No photo yet')->assertDontSee('gone.jpg');
    }

    private function found(string $result, ?string $note, int $property): void
    {
        $inspection = DB::table('hams_inspections')->insertGetId(['company_id' => $property, 'room_id' => DB::table('assets')->where('id', $this->asset)->value('location_id'),
            'checklist_id' => DB::table('hams_inspections')->count() + 1, 'inspector_id' => 1, 'inspector_name' => 'Ben Cruz', 'inspector_role' => 'staff', 'submitted_at' => '2026-05-01 02:30:00']);
        DB::table('hams_inspection_results')->insert(['inspection_id' => $inspection, 'company_id' => $property, 'asset_id' => $this->asset, 'result' => $result, 'note' => $note,
            'asset_tag' => 'MNL-01-00001', 'model_name' => 'TV', 'room_number' => '301', 'floor_name' => '3', 'created_at' => now()]);
    }

    public function test_a_defective_or_missing_asset_shows_its_problem_before_its_status()
    {
        $this->member();
        $this->get("/asset-registry/$this->asset")->assertOk()->assertDontSee('asset-problem')->assertSee('>In use<', false);

        $this->found('defective', 'Not cooling <b>', $this->property);
        $page = $this->get("/asset-registry/$this->asset")->assertOk()
            ->assertSeeInOrder(['asset-problem', 'Defective: Not cooling &lt;b&gt;', 'Reported by Ben Cruz on May 1, 2026', 'View inspection', 'Status: In use'], false)
            ->assertDontSee('Send for repair');
        // The other tabs have no problem block, so their heading carries the badge. The green one is gone from every tab.
        $this->get("/asset-registry/$this->asset/history")->assertSee('data-tone="danger">Defective<', false);
        $this->assertDoesNotMatchRegularExpression('/inventory-condition[^>]*>In use</', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/inventory-condition[^>]*>In use</', $this->get("/asset-registry/$this->asset/history")->getContent());

        // Maintenance Personnel have no inspection to open, but do have the room's assets.
        $this->member('Maintenance Personnel');
        $this->get("/asset-registry/$this->asset")->assertOk()->assertSee('Defective: Not cooling')->assertDontSee('View inspection')->assertSee('Open Room 301');

        $this->found('missing', null, $this->property);
        $this->get("/asset-registry/$this->asset/history")->assertSee('data-tone="missing">Missing<', false);
        $this->get("/asset-registry/$this->asset")->assertSee('<h2 id="asset-problem-title">Missing</h2>', false)->assertDontSee('Not cooling');

        $this->found('working', null, $this->property);
        $this->get("/asset-registry/$this->asset")->assertDontSee('asset-problem')->assertSee('>In use<', false);
    }

    public function test_what_happened_shows_the_newest_events_with_inspections_and_links_to_the_full_history()
    {
        $event = fn (string $action, string $at, ?string $summary = null) => DB::table('hams_asset_history')->insert(['company_id' => $this->property, 'asset_id' => $this->asset,
            'actor_id' => 1, 'actor_name' => 'Ana Reyes', 'role' => 'Property Admin', 'action' => $action, 'summary' => $summary, 'created_at' => $at]);
        $event('registered', '2026-03-01 02:00:00');
        $event('updated', '2026-03-02 02:00:00');
        $event('updated', '2026-03-03 02:00:00');
        $event('updated', '2026-03-04 02:00:00');
        $event('moved', '2026-04-01 02:00:00', 'Moved from 2 · 201 to 3 · 301');
        $this->found('defective', 'Not cooling', $this->property);

        // The approved design shows inspection results to everyone who can open the asset, Maintenance Personnel included.
        foreach (['Property Admin', 'Staff', 'Maintenance Personnel'] as $role) {
            $this->member($role);
            $this->get("/asset-registry/$this->asset")->assertOk()
                ->assertSeeInOrder(['What happened', route('hams.assets.history', $this->asset), 'Marked Defective', 'Ben Cruz, room inspection', 'Moved from 2 · 201 to 3 · 301', 'Ana Reyes', 'Edited'], false)
                ->assertDontSee('<strong>Registered</strong>', false);
            // "Full history" really has all of it.
            $this->get("/asset-registry/$this->asset/history")->assertOk()->assertSeeInOrder(['Marked Defective', 'Not cooling', 'Moved from 2 · 201', 'Edited', 'Registered']);
        }
    }

    public function test_also_in_the_room_lists_its_other_assets_with_problems_first()
    {
        $this->member();
        $this->get("/asset-registry/$this->asset")->assertOk()->assertSee('Also in Room 301')->assertSee('No other assets in this room.');

        $mine = (array) DB::table('assets')->where('id', $this->asset)->first();
        $add = fn (string $tag, array $extra = []) => DB::table('assets')->insertGetId($extra + ['asset_tag' => $tag, 'name' => 'Asset '.$tag]
            + array_intersect_key($mine, array_flip(['company_id', 'location_id', 'rtd_location_id', 'model_id', 'status_id'])));
        $working = $add('A-WORKING');
        $broken = $add('B-BROKEN');
        $add('C-NEW');
        $add('D-RETIRED', ['status_id' => Statuslabel::factory()->archived()->create()->id]);
        $add('E-DELETED', ['deleted_at' => now()]);
        $add('F-ELSEWHERE', ['location_id' => null]);
        $add('G-OTHER-HOTEL', ['company_id' => DB::table('companies')->insertGetId(['name' => 'Other', 'property_code' => 'CEB-01', 'created_at' => now()])]);
        [$own, $this->asset] = [$this->asset, $working];
        $this->found('working', null, $this->property);
        $this->asset = $broken;
        $this->found('defective', 'Loose door', $this->property);

        $this->get("/asset-registry/$own")->assertOk()->assertSeeInOrder(['Also in Room 301', 'B-BROKEN', 'Defective', 'A-WORKING', 'Working', 'C-NEW', 'In use'])
            ->assertSee(route('hams.assets.show', $broken), false)->assertDontSee('D-RETIRED')->assertDontSee('E-DELETED')->assertDontSee('F-ELSEWHERE')->assertDontSee('G-OTHER-HOTEL');

        // An asset in no room has no such card.
        DB::table('assets')->where('id', $own)->update(['location_id' => null]);
        $this->get("/asset-registry/$own")->assertOk()->assertDontSee('Also in');
    }

    public function test_requires_permission()
    {
        // Maintenance Personnel read everything but change nothing: no Add it links, no label, no upload.
        $this->member('Maintenance Personnel');
        $this->get("/asset-registry/$this->asset")->assertOk()->assertSee('details missing:')->assertDontSee('Add them')->assertDontSee('Add it')
            ->assertDontSee('Print label')->assertDontSee('Edit details')->assertDontSee('>Condition<', false);
        $this->get("/asset-registry/$this->asset/history")->assertOk();
        $this->get("/asset-registry/$this->asset/qr")->assertOk();
        $this->get("/asset-registry/$this->asset/label")->assertForbidden();
        $this->get("/asset-registry/$this->asset/files")->assertOk()->assertDontSee('Add files');
        $this->post("/asset-registry/$this->asset/files", ['file' => [UploadedFile::fake()->create('manual.pdf', 10)]])->assertForbidden();

        $this->member('Property Admin', '{}', DB::table('companies')->insertGetId(['name' => 'Other', 'property_code' => 'CEB-01', 'created_at' => now()]));
        foreach (['', '/history', '/files', '/qr', '/label'] as $page) {
            $this->get("/asset-registry/$this->asset$page")->assertNotFound();
        }

        $this->actingAs(User::factory()->superuser()->create());
        $this->get("/asset-registry/$this->asset/files")->assertForbidden();
    }

    public function test_purchase_details_and_photo_show_on_the_details_tab()
    {
        Storage::fake('public');
        Storage::disk('public')->put('assets/tv.jpg', 'x');
        DB::table('assets')->where('id', $this->asset)->update(['purchase_date' => '2025-03-14', 'purchase_cost' => '15999.50',
            'supplier_id' => $this->supplier, 'order_number' => 'PO-2025-0142', 'warranty_months' => 12,
            'hams_installed_on' => '2025-03-20', 'image' => 'tv.jpg']);
        $this->member();

        $this->get("/asset-registry/$this->asset")->assertOk()->assertSee('Mar 14, 2025')->assertSee('15,999.50')
            ->assertSee('Abenson')->assertSee('PO-2025-0142')->assertSee('Ended Mar 14, 2026')->assertSee('12 months')->assertSee('No longer covered')
            ->assertSee('Mar 20, 2025')->assertSee('tv.jpg')->assertDontSee('No photo yet');
    }

    public function test_scanning_the_qr_code_opens_the_asset_page_after_sign_in()
    {
        $user = User::factory()->withoutCompany()->create(['username' => 'tech@hams.test', 'permissions' => '{}']);
        $user->groups()->attach(Group::firstOrCreate(['name' => 'Maintenance Personnel'], ['permissions' => '{}']));
        $user->companies()->attach($this->property);

        $this->get("/hardware/$this->asset")->assertRedirect('/login');
        $this->post('/login', ['username' => 'tech@hams.test', 'password' => 'password'])->assertRedirect(url("/hardware/$this->asset"));
        $this->get("/hardware/$this->asset")->assertRedirect(route('hams.assets.show', $this->asset));
        $this->get(route('hams.assets.show', $this->asset))->assertOk()->assertSee('MNL-01-00001');

        // A QR of an asset that doesn't exist (or was deleted) says not found, not "no access".
        $this->get('/hardware/999999')->assertNotFound()->assertSee('Page not found');

        // Any other page, or another site, still lands on the workspace.
        foreach (['/workspace/users', 'https://evil.example.test/hardware/1'] as $intended) {
            $this->post('/logout');
            $this->withSession(['url.intended' => $intended])
                ->post('/login', ['username' => 'tech@hams.test', 'password' => 'password'])->assertRedirect(route('hams.workspace'));
        }
    }

    public function test_staff_add_files_that_everyone_can_download_and_nobody_can_remove()
    {
        Storage::fake('local');
        $staff = $this->member('Staff');

        $this->post("/asset-registry/$this->asset/files", ['notes' => 'Receipt'])
            ->assertSessionHasErrors(['file' => 'Choose at least one file to add.']);
        $this->post("/asset-registry/$this->asset/files", ['file' => [UploadedFile::fake()->create('manual.pdf', 20)], 'notes' => 'TV manual'])
            ->assertRedirect(route('hams.assets.files', $this->asset))->assertSessionHas('success', 'manual.pdf was added.');

        $log = DB::table('action_logs')->where('item_id', $this->asset)->where('action_type', 'uploaded')->first();
        $this->assertSame($staff->id, (int) $log->created_by);
        $this->assertSame('TV manual', $log->note);
        $this->assertDatabaseHas('hams_asset_history', ['asset_id' => $this->asset, 'action' => 'file_added', 'actor_id' => $staff->id, 'reason' => 'TV manual']);

        // Empty, wrong-type and too-big files are refused in plain words.
        $tooBig = (int) ceil(Helper::file_upload_max_size() / 1024) + 1;
        foreach ([
            [UploadedFile::fake()->create('blank.pdf', 0), 'blank.pdf is empty.'],
            [UploadedFile::fake()->create('setup.exe', 5), 'setup.exe is a type of file that can\'t be added.'],
            [UploadedFile::fake()->create('scan.pdf', $tooBig), 'One of the files is too big.'],
        ] as [$file, $message]) {
            $this->post("/asset-registry/$this->asset/files", ['file' => [$file]])->assertSessionHasErrors('file.0');
            $this->assertStringStartsWith($message, session('errors')->first('file.0'));
        }
        // The refused file is named once, beside the field, not again above the form.
        $page = $this->from("/asset-registry/$this->asset/files")->followingRedirects()
            ->post("/asset-registry/$this->asset/files", ['file' => [UploadedFile::fake()->create('setup.exe', 5)]])->getContent();
        $this->assertSame(1, substr_count($page, 'setup.exe is a type of file'));
        $this->assertSame(1, DB::table('action_logs')->where('item_id', $this->asset)->where('action_type', 'uploaded')->count());

        $this->member('Maintenance Personnel');
        // The list shows the name the file had, not the stored one.
        $this->get("/asset-registry/$this->asset/files")->assertSee('manual.pdf')->assertDontSee('>'.$log->filename.'<', false)->assertSee('TV manual');
        $this->get("/asset-registry/$this->asset/files/$log->id")->assertOk()->assertDownload();
        $this->get("/asset-registry/$this->asset/files/999999")->assertNotFound();

        $this->member();
        $this->delete("/asset-registry/$this->asset/files/$log->id")->assertStatus(405);
        $this->assertSame(1, DB::table('action_logs')->where('item_id', $this->asset)->where('action_type', 'uploaded')->count());
    }
}
