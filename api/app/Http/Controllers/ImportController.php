<?php

namespace App\Http\Controllers;

use App\Http\Resources\VideoResource;
use App\Models\SourceVideo;
use App\Services\Pipeline;
use Illuminate\Http\Request;

/**
 * FR-INGEST-02: import video dari link YouTube. Unduhan dikerjakan worker (yt-dlp);
 * hanya video dari channel yang sudah di-connect ke workspace yang diterima.
 */
class ImportController extends Controller
{
    public function store(Request $request, Pipeline $pipeline)
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:500'],
            'rights_confirmed' => ['accepted'],
        ], [
            'rights_confirmed.accepted' => 'Centang pernyataan bahwa kamu pemilik atau berhak atas video ini.',
        ]);

        $id = self::youtubeId($data['url']);
        abort_unless($id, 422, 'Link YouTube tidak dikenali. Contoh: https://www.youtube.com/watch?v=xxxxxxxxxxx');

        $ws = $this->workspace();
        abort_if($ws->channels()->doesntExist(), 422,
            'Hubungkan channel YouTube kamu dulu di Pengaturan. Import link hanya untuk video dari channel milikmu sendiri.');

        $existing = $ws->videos()->where('source_ref', $id)->where('status', 'importing')->first();
        abort_if($existing, 409, 'Video ini sedang diimpor.');

        $video = SourceVideo::create([
            'workspace_id' => $ws->id,
            'uploaded_by' => $request->user()->id,
            'origin' => 'youtube',
            'source_url' => "https://www.youtube.com/watch?v={$id}",
            'source_ref' => $id,
            'rights_confirmed_at' => now(),
            'title' => "Video YouTube {$id}",
            'status' => 'importing',
        ]);
        $video->update(['storage_key' => $video->dir().'/source.mp4']);
        $pipeline->dispatchImport($video);

        return (new VideoResource($video))->response()->setStatusCode(202);
    }

    /** Ambil id video (11 karakter) dari berbagai bentuk link YouTube. */
    public static function youtubeId(string $url): ?string
    {
        $url = trim($url);
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) {
            return $url;
        }
        $parts = parse_url(preg_match('#^https?://#i', $url) ? $url : "https://{$url}");
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        $candidate = match (true) {
            $host === 'youtu.be' => ltrim($path, '/'),
            in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com'], true) => (function () use ($parts, $path) {
                parse_str($parts['query'] ?? '', $q);
                if ($path === '/watch') {
                    return $q['v'] ?? null;
                }
                if (preg_match('#^/(shorts|live|embed|v)/([^/?]+)#', $path, $m)) {
                    return $m[2];
                }

                return null;
            })(),
            default => null,
        };
        $candidate = $candidate ? explode('/', $candidate)[0] : null;

        return $candidate && preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) ? $candidate : null;
    }
}
