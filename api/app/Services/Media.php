<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Object storage. Dev: disk lokal "media" yang dibagi dengan worker.
 * Produksi: ganti driver disk ke S3/R2 (API sama), URL jadi presigned.
 */
class Media
{
    public static function disk()
    {
        return Storage::disk('media');
    }

    public static function path(string $key): string
    {
        return self::disk()->path($key);
    }

    /** URL bertanda tangan, kadaluarsa ≤ 15 menit (PRD NFR Keamanan). */
    public static function url(?string $key, int $minutes = 15, ?string $downloadName = null): ?string
    {
        if (! $key || ! self::disk()->exists($key)) {
            return null;
        }

        $params = ['key' => $key];
        if ($downloadName) {
            $params['name'] = $downloadName;
        }

        return URL::temporarySignedRoute('media.show', now()->addMinutes($minutes), $params);
    }
}
