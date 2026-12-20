<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class MediaProbe
{
    /** @return array{duration_sec:int,width:?int,height:?int,has_video:bool,has_audio:bool} */
    public function probe(string $absolutePath): array
    {
        $result = Process::timeout(60)->run([
            config('quicklip.ffprobe'), '-v', 'error', '-print_format', 'json',
            '-show_format', '-show_streams', $absolutePath,
        ]);

        if (! $result->successful()) {
            throw new RuntimeException('File bukan video yang bisa dibaca.');
        }

        $data = json_decode($result->output(), true);
        $video = collect($data['streams'] ?? [])->firstWhere('codec_type', 'video');
        $audio = collect($data['streams'] ?? [])->firstWhere('codec_type', 'audio');

        return [
            'duration_sec' => (int) round((float) ($data['format']['duration'] ?? 0)),
            'width' => $video['width'] ?? null,
            'height' => $video['height'] ?? null,
            'video_codec' => isset($video['codec_name']) ? mb_substr((string) $video['codec_name'], 0, 32) : null,
            'has_video' => $video !== null,
            'has_audio' => $audio !== null,
        ];
    }
}
