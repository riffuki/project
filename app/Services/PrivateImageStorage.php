<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PrivateImageStorage
{
    /** Save a verified raster image outside the public web root. */
    public function store(UploadedFile $file, string $directory, int $maxKilobytes = 5120, int $maxDimension = 6000, string $field = 'photo'): string
    {
        if (! $file->isValid() || $file->getSize() > ($maxKilobytes * 1024)) {
            throw ValidationException::withMessages([$field => 'File foto tidak valid atau melebihi batas ukuran.']);
        }

        $realPath = $file->getRealPath();
        $image = $realPath ? @getimagesize($realPath) : false;
        $mime = is_array($image) ? ($image['mime'] ?? '') : '';
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if (! isset($extensions[$mime]) || ! is_array($image)) {
            throw ValidationException::withMessages([$field => 'Foto harus berupa JPG, PNG, atau WebP yang valid.']);
        }

        [$width, $height] = [$image[0] ?? 0, $image[1] ?? 0];
        if ($width < 1 || $height < 1 || $width > $maxDimension || $height > $maxDimension) {
            throw ValidationException::withMessages([$field => 'Dimensi foto tidak valid atau terlalu besar.']);
        }

        $path = $file->storeAs($directory, Str::uuid().'.'.$extensions[$mime], 'private');
        if (! $path) {
            throw new \RuntimeException('Foto gagal disimpan ke penyimpanan privat.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path && preg_match('#\A[a-z0-9-]+/[A-Za-z0-9_-]{8,80}\.(?:jpe?g|png|webp)\z#i', $path)) {
            Storage::disk('private')->delete($path);
        }
    }
}
