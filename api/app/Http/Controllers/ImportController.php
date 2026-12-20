<?php

namespace App\Http\Controllers;

use App\Http\Resources\VideoResource;
use App\Models\SourceVideo;
use App\Services\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * FR-INGEST-02: import video dari link YouTube atau Vidio publik. Unduhan dikerjakan worker (yt-dlp).
 * Kredit ke pemilik aslinya selalu dicantumkan (SourceVideo::sourceCredit). Video yang dilindungi
 * (Vidio Premier, siaran live, DRM, wajib login) ditolak — tidak ada upaya menembus perlindungan.
 */
class ImportController extends Controller
{
    public function store(Request $request, Pipeline $pipeline)
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:500'],
            'rights_confirmed' => ['sometimes', 'boolean'],
        ]);

        $source = self::parseSource($data['url']);
        if (isset($source['error'])) {
            abort(422, $source['error']);
        }
        abort_unless($source !== null, 422, 'Link tidak dikenali. Tempel link video YouTube (youtube.com/watch?v=…) atau Vidio (vidio.com/watch/…).');
        if ($source['origin'] === 'vidio' && ! ($data['rights_confirmed'] ?? false)) {
            throw ValidationException::withMessages(['rights_confirmed' => 'Centang konfirmasi bahwa Anda punya hak memakai video Vidio ini.']);
        }

        $ws = $this->workspace();

        $existing = $ws->videos()->where('origin', $source['origin'])->where('source_ref', $source['ref'])->where('status', 'importing')->first();
        abort_if($existing, 409, 'Video ini sedang diimpor.');

        $video = SourceVideo::create([
            'workspace_id' => $ws->id,
            'uploaded_by' => $request->user()->id,
            'origin' => $source['origin'],
            'source_url' => $source['url'],
            'source_ref' => $source['ref'],
            'rights_confirmed_at' => ($data['rights_confirmed'] ?? false) ? now() : null,
            'title' => 'Video '.SourceVideo::PLATFORMS[$source['origin']]." {$source['ref']}",
            'status' => 'importing',
        ]);
        $video->update(['storage_key' => $video->dir().'/source.mp4']);
        $pipeline->dispatchImport($video);

        return (new VideoResource($video))->response()->setStatusCode(202);
    }

    /**
     * Kenali sumber dari link. Null = bukan link yang didukung; ['error' => …] = dikenali tapi tidak boleh diimpor.
     *
     * @return array{origin: string, ref: string, url: string}|array{error: string}|null
     */
    public static function parseSource(string $url): ?array
    {
        if ($id = self::youtubeId($url)) {
            return ['origin' => 'youtube', 'ref' => $id, 'url' => "https://www.youtube.com/watch?v={$id}"];
        }

        return self::vidioSource($url);
    }

    /**
     * Link Vidio publik: vidio.com/watch/{id}-{slug} (atau /embed/). Query (utm_*, dll.) dibuang.
     *
     * @return array{origin: string, ref: string, url: string}|array{error: string}|null
     */
    public static function vidioSource(string $url): ?array
    {
        $url = trim($url);
        // Kode embed <iframe src="…"> atau link yang tersalin bersama atribut HTML: ambil URL Vidio-nya saja.
        if (preg_match('#(?:https?://)?(?:www\.|m\.)?vidio\.com/[^\s"\'<>]+#i', $url, $found)) {
            $url = $found[0];
        }
        $parts = parse_url(preg_match('#^https?://#i', $url) ? $url : "https://{$url}");
        $host = strtolower($parts['host'] ?? '');
        if (! in_array($host, ['vidio.com', 'www.vidio.com', 'm.vidio.com'], true)) {
            return null;
        }
        $path = $parts['path'] ?? '';
        if (preg_match('#^/(premier|live)/#', $path, $m)) {
            return ['error' => $m[1] === 'live'
                ? 'Siaran live Vidio tidak bisa diimpor.'
                : 'Video ini dilindungi oleh Vidio (Premier) dan tidak bisa diimpor.'];
        }
        if (! preg_match('#^/(?:watch|embed)/(\d{1,12})(?:-([a-z0-9-]{1,200}))?/?$#i', $path, $m)) {
            return null;
        }
        $slug = strtolower($m[2] ?? '') ?: 'video';

        return ['origin' => 'vidio', 'ref' => $m[1], 'url' => 'https://www.vidio.com/watch/'.$m[1].'-'.$slug];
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
