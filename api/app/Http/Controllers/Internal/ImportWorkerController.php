<?php

namespace App\Http\Controllers\Internal;

use App\Models\SourceVideo;
use App\Services\Media;
use App\Services\VideoFinalizer;
use Illuminate\Http\Request;

/**
 * Webhook internal untuk import YouTube. Worker: GET konteks → kirim "meta" (Laravel memutuskan
 * boleh/tidak) → unduh sambil kirim "progress" → "imported" (validasi file) atau "failed".
 */
class ImportWorkerController
{
    public function context(SourceVideo $video)
    {
        $ws = $video->workspace;

        return response()->json([
            'video' => $video->only(['id', 'status', 'source_url', 'source_ref', 'storage_key']),
            'media_root' => Media::path(''),
            'max_duration_sec' => min(config('quicklip.upload.max_duration_sec'), $ws->plan->max_video_minutes * 60),
            'max_bytes' => config('quicklip.upload.max_bytes'),
        ]);
    }

    public function event(Request $request, SourceVideo $video, VideoFinalizer $finalizer)
    {
        $type = $request->validate(['type' => ['required', 'in:meta,progress,imported,failed']])['type'];
        if ($video->status !== 'importing') {
            return response()->json(['ok' => false, 'error' => 'Import sudah tidak aktif.'], 409);
        }

        switch ($type) {
            case 'meta':
                $d = $request->validate([
                    'title' => ['required', 'string', 'max:300'],
                    'channel_id' => ['nullable', 'string', 'max:64'],
                    'channel_title' => ['nullable', 'string', 'max:200'],
                    'duration_sec' => ['nullable', 'integer', 'min:0'],
                    'is_live' => ['boolean'],
                ]);
                $video->update([
                    'title' => mb_substr($d['title'], 0, 200),
                    'source_channel_id' => $d['channel_id'] ?? null,
                    'source_channel_title' => $d['channel_title'] ?? null,
                    'duration_sec' => $d['duration_sec'] ?? null,
                ]);
                if ($error = $this->rejection($video, $d)) {
                    $video->update(['status' => 'failed', 'error' => $error]);

                    return response()->json(['ok' => false, 'error' => $error]);
                }

                return response()->json(['ok' => true]);

            case 'progress':
                $d = $request->validate(['downloaded' => ['required', 'integer', 'min:0'], 'total' => ['nullable', 'integer', 'min:0']]);
                $video->update(['uploaded_bytes' => $d['downloaded'], 'size_bytes' => $d['total'] ?: $video->size_bytes]);

                return response()->json(['ok' => true]);

            case 'imported':
                abort_unless(is_file(Media::path($video->storage_key)), 422, 'File hasil unduhan tidak ditemukan.');
                $error = $finalizer->finalize($video);

                return response()->json(['ok' => $error === null, 'error' => $error]);

            default: // failed
                $d = $request->validate(['error' => ['required', 'string', 'max:500']]);
                $video->update(['status' => 'failed', 'error' => $d['error']]);

                return response()->json(['ok' => true]);
        }
    }

    /** FR-INGEST-02 + batas plan. Dicek di sini (bukan di worker) supaya aturan bisnis ada di satu tempat. */
    private function rejection(SourceVideo $video, array $meta): ?string
    {
        $ws = $video->workspace;
        if ($meta['is_live'] ?? false) {
            return 'Siaran yang masih live belum bisa diimpor. Tunggu sampai siarannya selesai.';
        }
        // Berlaku juga di mode mock: channel mock bisa diberi ID channel asli saat dihubungkan.
        $owned = ($meta['channel_id'] ?? null) && $ws->channels()->where('channel_id', $meta['channel_id'])->exists();
        if (! $owned) {
            return 'Video ini bukan dari channel YouTube yang terhubung ke workspace kamu. Import link hanya untuk video milik sendiri; untuk video lain, unggah file yang kamu punya hak pakainya.';
        }
        $max = min(config('quicklip.upload.max_duration_sec'), $ws->plan->max_video_minutes * 60);
        if (($meta['duration_sec'] ?? 0) > $max) {
            return $max < config('quicklip.upload.max_duration_sec')
                ? "Plan {$ws->plan->name} mendukung video maksimal {$ws->plan->max_video_minutes} menit."
                : 'Durasi maksimal 3 jam.';
        }

        return null;
    }
}
