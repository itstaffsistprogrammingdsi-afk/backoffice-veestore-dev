<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class UploadedImageExtension
{
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/x-png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function resolve(UploadedFile $file): string
    {
        $mime = strtolower((string) $file->getMimeType());
        $extension = self::MIME_EXTENSIONS[$mime] ?? null;

        if ($extension === null) {
            throw ValidationException::withMessages([
                'image' => 'Format gambar tidak didukung. Gunakan JPG, PNG, atau WEBP.',
            ]);
        }

        return $extension;
    }
}
