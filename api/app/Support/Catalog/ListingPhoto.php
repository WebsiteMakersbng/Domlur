<?php

namespace App\Support\Catalog;

use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Listing artwork stays on the private disk. Controllers enforce who can read it. */
final class ListingPhoto
{
    public const RULES = ['sometimes', 'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'];

    /** One file in a multi-photo upload (`photos[]`). */
    public const FILE_RULES = ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'];

    /** Most photos one service can show. */
    public const MAX = 8;

    /** A gallery from the stored list, falling back to the single cover photo of older rows. */
    public static function gallery(?array $paths, ?string $cover): array
    {
        $paths = array_values(array_filter($paths ?? []));

        return $paths ?: ($cover ? [$cover] : []);
    }

    /** One URL per photo; `i` picks the photo and `v` changes when the file does, so caches never show a stale one. */
    public static function urls(string $endpoint, array $paths): array
    {
        return array_map(
            fn (string $path, int $i) => $endpoint.'?i='.$i.'&v='.substr(hash('sha256', $path), 0, 16),
            array_values($paths), array_keys(array_values($paths)),
        );
    }

    /** The photo a request asks for with `?i=` (the cover when absent). */
    public static function pick(array $paths, Request $request): ?string
    {
        $i = filter_var($request->query('i', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $i === false ? null : ($paths[$i] ?? null);
    }

    public static function store(UploadedFile $file): string
    {
        $path = $file->store('catalog-listing-photos', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be saved. Please try again.']);
        }

        return $path;
    }

    public static function discard(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    public static function url(string $endpoint, ?string $path): ?string
    {
        return $path ? $endpoint.'?v='.substr(hash('sha256', $path), 0, 16) : null;
    }

    public static function response(?string $path)
    {
        $disk = Storage::disk('local');
        if (! $path || ! $disk->exists($path)) {
            return ApiResponse::error('photo_not_found', 'That photo is not available.', 404);
        }

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
