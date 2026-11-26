<?php

namespace App\Support\Catalog;

use App\Support\ApiResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** A service's optional video. Private disk; controllers decide who may watch it. */
final class ListingVideo
{
    public const MIME_TYPES = ['video/mp4', 'video/webm', 'video/quicktime'];

    public static function maxMb(): int
    {
        return max(1, (int) config('marketplace.video.max_mb', 50));
    }

    public static function rules(): array
    {
        return ['sometimes', 'required', 'file', 'mimetypes:'.implode(',', self::MIME_TYPES), 'max:'.(self::maxMb() * 1024)];
    }

    /** Plain words for the two ways a video upload usually fails. */
    public static function messages(): array
    {
        $server = ini_get('upload_max_filesize') ?: 'its limit';

        return [
            'video.uploaded' => "The video did not finish uploading. It may be larger than this server accepts ({$server}). Try a shorter or smaller video.",
            'video.max' => 'The video must be '.self::maxMb().' MB or smaller.',
            'video.mimetypes' => 'Choose an MP4, WebM or MOV video.',
        ];
    }

    public static function store(UploadedFile $file): string
    {
        $path = $file->store('catalog-listing-videos', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['video' => 'The video could not be saved. Please try again.']);
        }

        return $path;
    }

    public static function url(string $endpoint, ?string $path): ?string
    {
        return $path ? $endpoint.'?v='.substr(hash('sha256', $path), 0, 16) : null;
    }

    /** Streams the file with byte ranges, so players can seek without downloading the whole video. */
    public static function response(?string $path)
    {
        $disk = Storage::disk('local');
        if (! $path || ! $disk->exists($path)) {
            return ApiResponse::error('video_not_found', 'That video is not available.', 404);
        }

        return response()->file($disk->path($path), [
            'Content-Type' => $disk->mimeType($path) ?: 'video/mp4',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
