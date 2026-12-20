<?php

namespace App\Services;

use App\Models\SourceVideo;
use Throwable;

/**
 * Validasi akhir file sumber (upload maupun import YouTube): harus video dengan audio,
 * durasi sesuai batas global & plan. Mengisi metadata dan masa retensi.
 */
class VideoFinalizer
{
    public function __construct(private MediaProbe $probe) {}

    /** @return string|null pesan error untuk user, null jika lolos */
    public function finalize(SourceVideo $video): ?string
    {
        $ws = $video->workspace;
        $path = Media::path($video->storage_key);

        try {
            $meta = $this->probe->probe($path);
        } catch (Throwable) {
            $video->update(['status' => 'failed', 'error' => 'File bukan video yang bisa dibaca.']);

            return $video->error;
        }

        $error = match (true) {
            ! $meta['has_video'] => 'File tidak berisi track video.',
            ! $meta['has_audio'] => 'Video tidak punya audio, jadi tidak bisa ditranskrip.',
            $meta['duration_sec'] > config('quicklip.upload.max_duration_sec') => 'Durasi maksimal 3 jam.',
            $meta['duration_sec'] > $ws->plan->max_video_minutes * 60 => "Plan {$ws->plan->name} mendukung video maksimal {$ws->plan->max_video_minutes} menit.",
            default => null,
        };

        $retention = config('quicklip.retention_days')[$ws->isFree() ? 'free' : 'paid'];
        $video->update([
            'status' => $error ? 'failed' : 'uploaded',
            'error' => $error,
            'duration_sec' => $meta['duration_sec'],
            'width' => $meta['width'],
            'height' => $meta['height'],
            'size_bytes' => filesize($path) ?: $video->size_bytes,
            'mime' => mime_content_type($path) ?: null,
            'video_codec' => $meta['video_codec'] ?? null,
            'expires_at' => now()->addDays($retention),
        ]);

        return $error;
    }
}
