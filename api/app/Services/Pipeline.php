<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\ProcessingJob;
use App\Models\SourceVideo;
use Illuminate\Support\Facades\Redis;

/**
 * Laravel tidak pernah memproses video sendiri: ia hanya menaruh pesan ke Redis Streams.
 * Worker Python (consumer group "workers") yang mengerjakan tiap tahap.
 */
class Pipeline
{
    public const STREAM = 'quicklip:jobs';

    public function dispatchJob(ProcessingJob $job): void
    {
        $this->publish([
            'type' => 'clip_job',
            'job_id' => $job->id,
        ]);
    }

    public function dispatchImport(SourceVideo $video): void
    {
        $this->publish([
            'type' => 'import_video',
            'video_id' => $video->id,
        ]);
    }

    public function dispatchRender(Clip $clip, string $quality): void
    {
        $this->publish([
            'type' => 'render_clip',
            'clip_id' => $clip->id,
            'quality' => $quality, // preview | final
        ]);
    }

    public function dispatchTranslate(Clip $clip): void
    {
        $this->publish([
            'type' => 'translate_clip',
            'clip_id' => $clip->id,
        ]);
    }

    /** Transkripsi (+ terjemahan) rekaman dubbing yang diunggah kreator. */
    public function dispatchDub(Clip $clip): void
    {
        $this->publish([
            'type' => 'dub_clip',
            'clip_id' => $clip->id,
        ]);
    }

    /** Analisis niche video + referensi judul per clip. $mode: ai | local. */
    /**
     * Deskripsi otomatis: worker meminta Claude menulisnya mengikuti gaya template. Bila Claude
     * tidak tersambung, deskripsi dari template (sudah diisi server) tetap dipakai.
     */
    public function dispatchDescribe(Clip $clip, string $template): void
    {
        $this->publish([
            'type' => 'describe_clip',
            'clip_id' => $clip->id,
            'template' => $template,
        ]);
    }

    /** Thumbnail clip dari frame pilihan + teks, sesuai clips.cover_settings. */
    public function dispatchCover(Clip $clip): void
    {
        $this->publish([
            'type' => 'cover_clip',
            'clip_id' => $clip->id,
        ]);
    }

    public function dispatchNiche(SourceVideo $video, string $mode): void
    {
        $this->publish([
            'type' => 'niche_video',
            'video_id' => $video->id,
            'mode' => $mode,
        ]);
    }

    private function publish(array $payload): void
    {
        $payload['at'] = now()->toIso8601String();
        Redis::connection()->client()->xAdd(
            self::STREAM,
            '*',
            ['payload' => json_encode($payload)],
        );
    }
}
