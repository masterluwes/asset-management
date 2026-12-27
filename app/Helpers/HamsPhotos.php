<?php

namespace App\Helpers;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Exception\ImageException;
use Intervention\Image\ImageManagerStatic as Image;

/** Photos taken in HAMS. Those of a problem can show a guest's room, so only signed-in people of that property see them. */
class HamsPhotos
{
    private const FOLDER = 'private_uploads/hams-problems/';

    private const LONGEST_SIDE = 2000;

    /** A small file can still unpack into a picture that uses up the server's memory; 12.2 MP is a usual phone photo. */
    private const MOST_PIXELS = 12_500_000;

    private const MEMORY = 256 * 1024 * 1024;

    /** The picture drawn again: turned upright, without the place, device and anything else hidden in the file. */
    public static function clean(UploadedFile $photo): string
    {
        [$width, $height] = @getimagesize($photo->getRealPath()) ?: [0, 0];
        try {
            if (! $width || $width * $height > self::MOST_PIXELS) {
                throw new ImageException;
            }
            // The library holds the full picture twice while it opens it: about 100 MB for a phone photo, and PHP's usual limit is 128 MB.
            if (ini_parse_quantity((string) ini_get('memory_limit')) > 0 && ini_parse_quantity((string) ini_get('memory_limit')) < self::MEMORY) {
                ini_set('memory_limit', (string) self::MEMORY);
            }
            // Made smaller before it is turned: turning needs a second copy, which at full size is too much memory.
            $image = Image::make($photo->getRealPath())->resize(self::LONGEST_SIDE, self::LONGEST_SIDE, function ($size) {
                $size->aspectRatio();
                $size->upsize();
            });
            if (function_exists('exif_read_data')) {
                $image->orientate();
            }

            return (string) $image->encode($photo->extension(), 85);
        } catch (ImageException) {
            throw ValidationException::withMessages(['photo' => trans('hams/assets.photo_invalid')]);
        }
    }

    /** Keeps the photo of a problem in the property's own folder and returns its name. */
    public static function saveProblem(int $property, UploadedFile $photo): string
    {
        $name = Str::random(40).'.'.$photo->extension();
        Storage::put(self::FOLDER.$property.'/'.$name, self::clean($photo));

        return $name;
    }

    public static function problemPath(int $property, string $name): string
    {
        return self::FOLDER.$property.'/'.$name;
    }

    public static function problemUrl(string $name): string
    {
        return route('hams.assets.problem-photo', $name);
    }
}
