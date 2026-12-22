<?php

namespace App\Http\Controllers;

use App\Helpers\StorageHelper;
use App\Http\Requests\HamsAssetFileRequest;
use App\Http\Traits\ResolvesHamsProperty;
use App\Models\Asset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Files tab of an asset (TI2-185): manuals, receipts and photos. Everyone of the property may see and download
 * them; the Property Admin and Staff may add them. Files are never deleted here: each one stays with who added it and when.
 * They are stored the way Snipe-IT stores asset files, so they also show in Snipe-IT's own Files tab.
 */
class HamsAssetFilesController extends Controller
{
    use ResolvesHamsProperty;

    public function index(int $asset): View
    {
        $property = $this->propertyId();
        $record = HamsAssetRecordController::asset($property, $asset);

        return view('hams.assets.files', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'asset' => (object) ['id' => $record->id, 'asset_tag' => $record->asset_tag],
            'files' => $this->files($record)->leftJoin('users', 'users.id', '=', 'action_logs.created_by')
                ->orderByDesc('action_logs.id')
                ->get(['action_logs.id', 'action_logs.filename', 'action_logs.note', 'action_logs.created_at',
                    'users.first_name', 'users.last_name']),
            // The name the file had when it was added; files added in Snipe-IT itself only have the stored name.
            'originalNames' => DB::table('hams_asset_history')->where('asset_id', $record->id)->where('action', 'file_added')->pluck('changes')
                ->map(fn ($changes) => json_decode($changes, true))
                ->mapWithKeys(fn ($changes) => [$changes['meta']['filename'] ?? '' => $changes['File']['new'] ?? null]),
            'canUpload' => in_array(auth()->user()->hamsRole(), ['property', 'staff'], true),
            'maxSize' => \App\Helpers\Helper::file_upload_max_size_readable(),
        ]);
    }

    public function store(HamsAssetFileRequest $request, int $asset): RedirectResponse
    {
        $property = $this->propertyId(['property', 'staff']);
        $record = HamsAssetRecordController::asset($property, $asset);

        $names = [];
        foreach ($request->file('file') as $file) {
            $name = $request->handleFile(self::getMapStoragePath()['assets'], self::getMapFilePrefix()['assets'].'-'.$record->id, $file);
            $record->logUpload($name, $request->input('notes'));
            HamsAssetRecordController::record($property, $record->id, 'file_added', [
                'File' => ['old' => null, 'new' => $file->getClientOriginalName()],
                'meta' => ['filename' => $name],
            ], null, $request->input('notes') ?: null);
            $names[] = $file->getClientOriginalName();
        }

        return to_route('hams.assets.files', $record->id)
            ->with('success', trans_choice('hams/assets.files_added', count($names), ['count' => count($names), 'name' => $names[0]]));
    }

    public function download(int $asset, int $file): Response
    {
        $record = HamsAssetRecordController::asset($this->propertyId(), $asset);
        $log = $this->files($record)->where('action_logs.id', $file)->first(['action_logs.filename']);
        $path = self::getMapStoragePath()['assets'].($log->filename ?? '');
        abort_unless($log && Storage::exists($path), 404);

        return StorageHelper::downloader($path);
    }

    private function files(Asset $asset)
    {
        return DB::table('action_logs')->where('action_logs.item_type', Asset::class)->where('action_logs.item_id', $asset->id)
            ->where('action_logs.action_type', 'uploaded')->whereNotNull('action_logs.filename')->whereNull('action_logs.deleted_at');
    }
}
