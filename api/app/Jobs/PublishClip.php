<?php

namespace App\Jobs;

use App\Models\Publication;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * FR-PUB-02/03: upload ke YouTube (resumable upload, status.publishAt) dengan retry backoff.
 * Mode mock mensimulasikan upload sampai OAuth & kuota YouTube Data API siap.
 */
class PublishClip implements ShouldQueue
{
    use Queueable;

    public int $tries = 40;

    public function __construct(public string $publicationId) {}

    public function backoff(): array
    {
        return [10, 30, 60, 120, 300];
    }

    public function handle(): void
    {
        $pub = Publication::with(['clip', 'channel'])->find($this->publicationId);
        if (! $pub || in_array($pub->status, ['published', 'canceled'], true) || $pub->youtube_video_id) {
            return;
        }

        $clip = $pub->clip;
        if (! $clip->final_key || $clip->final_stale) {
            if ($clip->render_status === 'failed') {
                $pub->update(['status' => 'failed', 'error' => 'Render final gagal. Coba render ulang clip.']);

                return;
            }
            $this->release(10); // tunggu render final selesai

            return;
        }

        $pub->update(['status' => 'uploading', 'attempts' => $pub->attempts + 1]);

        if (! $pub->channel->is_mock) {
            throw new RuntimeException('Upload YouTube asli belum diimplementasikan (butuh OAuth + audit API).');
        }

        usleep(800_000); // simulasi resumable upload
        // Video terjadwal sudah terupload tapi baru tayang di status.publishAt; disinkronkan quicklip:sync-publications.
        $pub->update([
            'status' => $pub->publish_at?->isFuture() ? 'scheduled' : 'published',
            'youtube_video_id' => 'mock'.Str::random(7),
            'error' => null,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Publication::whereKey($this->publicationId)->update(['status' => 'failed', 'error' => $e->getMessage()]);
    }
}
