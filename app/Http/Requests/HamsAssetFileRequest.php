<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Rules\AllowedUploadExtension;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Files added to an asset (TI2-185): Snipe-IT's allowed types and size limit, with plain-word errors,
 * and empty files refused.
 */
class HamsAssetFileRequest extends UploadFileRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'array', 'max:10'],
            'file.*' => [
                'bail', 'required', 'file',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile && $value->getSize() === 0) {
                        $fail(trans('hams/assets.file_empty', ['name' => $value->getClientOriginalName()]));
                    }
                },
                function (string $attribute, mixed $value, Closure $fail): void {
                    (new AllowedUploadExtension(config('filesystems.allowed_upload_extensions_array')))
                        ->validate($attribute, $value, fn () => $fail(trans('hams/assets.file_type', ['name' => $value->getClientOriginalName()])));
                },
                // Laravel's file max: is in kilobytes; Snipe-IT's limit is in bytes.
                'max:'.(int) ceil(Helper::file_upload_max_size() / 1024),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => trans('hams/assets.files_choose'),
            'file.max' => trans('hams/assets.files_too_many'),
            'file.*.max' => trans('hams/assets.file_too_big', ['max' => Helper::file_upload_max_size_readable()]),
            'file.*.uploaded' => trans('hams/assets.file_too_big', ['max' => Helper::file_upload_max_size_readable()]),
        ];
    }
}
