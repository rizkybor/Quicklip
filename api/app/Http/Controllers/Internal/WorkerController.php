<?php

namespace App\Http\Controllers\Internal;

use App\Models\Clip;
use App\Models\JobStep;
use App\Models\ProcessingJob;
use App\Models\Transcript;
use App\Services\CreditService;
use App\Services\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Webhook internal dari worker Python. Worker tidak menyentuh database:
 * ia mengambil konteks lewat GET dan melaporkan hasil tiap tahap lewat POST.
 */
class WorkerController
{
    public function jobContext(ProcessingJob $job)
    {
        $video = $job->video;

        return response()->json([
            'job' => $job->only(['id', 'status', 'settings', 'workspace_id']),
            'steps' => $job->steps()->get(['name', 'status'])->pluck('status', 'name'),
            'video' => $video->only(['id', 'title', 'origin', 'duration_sec', 'width', 'height', 'storage_key', 'proxy_key', 'source_channel_title']) + ['dir' => $video->dir()],
            'transcript' => $video->transcript?->only(['language', 'words', 'speakers']),
            'media_root' => Media::path(''),
        ]);
    }

    public function jobEvent(Request $request, ProcessingJob $job, CreditService $credits)
    {
        $event = $request->validate(['type' => ['required', 'string']])['type'];
        $video = $job->video;

        switch ($event) {
            case 'step':
                $d = $request->validate([
                    'step' => ['required', 'string'], 'status' => ['required', 'in:running,succeeded,failed'],
                    'progress' => ['integer', 'between:0,100'], 'meta' => ['array'],
                ]);
                $step = JobStep::where('processing_job_id', $job->id)->where('name', $d['step'])->firstOrFail();
                $step->fill([
                    'status' => $d['status'],
                    'progress' => $d['status'] === 'succeeded' ? 100 : ($d['progress'] ?? $step->progress),
                    'meta' => array_merge($step->meta ?? [], $d['meta'] ?? []),
                ]);
                if ($d['status'] === 'running' && ! $step->started_at) {
                    $step->started_at = now();
                    $step->attempt++;
                }
                if ($d['status'] !== 'running') {
                    $step->finished_at = now();
                }
                $step->save();
                if ($job->status === 'queued') {
                    $job->update(['status' => 'running', 'started_at' => now()]);
                }
                break;

            case 'video_meta':
                $video->update($request->validate([
                    'proxy_key' => ['required', 'string'], 'thumbnail_key' => ['nullable', 'string'],
                ]));
                break;

            case 'transcript':
                $d = $request->validate(['language' => ['required', 'string'], 'words' => ['required', 'array'], 'speakers' => ['array']]);
                Transcript::updateOrCreate(['source_video_id' => $video->id], $d + ['speakers' => []]);
                break;

            case 'clips':
                $d = $request->validate(['clips' => ['present', 'array']]);
                DB::transaction(function () use ($job, $video, $d) {
                    // Job ulang untuk video yang sama mengganti kandidat yang belum pernah dipublish.
                    $video->clips()->whereDoesntHave('publications')->forceDelete();
                    foreach ($d['clips'] as $i => $c) {
                        Clip::create([
                            'id' => $c['id'] ?? null,
                            'workspace_id' => $job->workspace_id,
                            'source_video_id' => $video->id,
                            'processing_job_id' => $job->id,
                            'rank' => $i + 1,
                            'start_ms' => $c['start_ms'],
                            'end_ms' => $c['end_ms'],
                            'viral_score' => $c['viral_score'],
                            'hook' => $c['hook'],
                            'reason' => $c['reason'] ?? null,
                            'standalone_context' => $c['standalone_context'] ?? true,
                            'title' => $c['title'] ?? null,
                            'description' => $video->withCredit($c['description'] ?? null),
                            'hashtags' => $c['hashtags'] ?? [],
                            'title_options' => $c['title_options'] ?? [],
                            'caption_template' => $job->settings['caption_template'] ?? 'bold_pop',
                            'caption_style' => ['position' => 'bottom', 'uppercase' => false, 'emoji' => false],
                            'crop' => $c['crop'] ?? ['mode' => 'center', 'x' => 0.5],
                            'source_credit' => $video->origin === 'youtube',
                            'channel_watermark' => $video->workspace->watermark_text && $video->workspace->watermark_default,
                            'quality' => $c['quality'] ?? [],
                            'status' => 'candidate',
                        ]);
                    }
                });

                return response()->json([
                    'clips' => $video->clips()->orderBy('rank')->get(['id', 'rank', 'start_ms', 'end_ms', 'viral_score']),
                ]);

            case 'completed':
                $job->update(['status' => 'succeeded', 'finished_at' => now()]);
                $video->update(['status' => 'ready']);
                break;

            case 'failed':
                $error = $request->input('error', 'Terjadi kesalahan saat memproses video.');
                DB::transaction(function () use ($job, $video, $credits, $error) {
                    $locked = ProcessingJob::whereKey($job->id)->lockForUpdate()->first();
                    if ($locked->status === 'failed') {
                        return; // idempotent: refund hanya sekali
                    }
                    $locked->update(['status' => 'failed', 'error' => $error, 'finished_at' => now()]);
                    $video->update(['status' => 'failed', 'error' => $error]);
                    if ($locked->credits_reserved > 0) {
                        $credits->refund($job->workspace, $locked->credits_reserved, "Refund job gagal: {$video->title}", $locked);
                    }
                });
                break;

            default:
                abort(422, "Event tidak dikenal: {$event}");
        }

        return response()->json(['ok' => true]);
    }

    public function clipContext(Clip $clip)
    {
        $video = $clip->video()->with('transcript')->first();
        $ws = $clip->workspace()->with(['plan', 'brandKit'])->first();

        return response()->json([
            'clip' => $clip->only(['id', 'rank', 'start_ms', 'end_ms', 'caption_template', 'caption_style', 'crop', 'final_key', 'preview_key']),
            'words' => $clip->setRelation('video', $video)->words(),
            'video' => $video->only(['id', 'storage_key', 'proxy_key', 'width', 'height', 'duration_sec']) + ['dir' => $video->dir()],
            'render' => [
                'watermark' => (bool) $ws->plan->feature('watermark'),
                'max_height' => (int) $ws->plan->feature('max_height', 1920),
                'brand' => $ws->brandKit?->only(['font', 'colors', 'caption_template']),
                'source_credit' => $clip->source_credit ? $video->sourceCredit()['overlay'] ?? null : null,
                'channel_watermark' => $clip->channel_watermark ? $ws->watermark_text : null,
                'channel_watermark_style' => $ws->watermarkStyle(),
            ],
            'media_root' => Media::path(''),
        ]);
    }

    public function clipEvent(Request $request, Clip $clip)
    {
        $d = $request->validate([
            'type' => ['required', 'in:rendering,rendered,failed'],
            'quality' => ['required', 'in:preview,final'],
            'key' => ['nullable', 'string'],
            'thumbnail_key' => ['nullable', 'string'],
            'error' => ['nullable', 'string'],
        ]);

        match ($d['type']) {
            'rendering' => $clip->update(['render_status' => 'rendering']),
            'rendered' => $clip->update($d['quality'] === 'final'
                ? ['final_key' => $d['key'], 'final_stale' => false, 'render_status' => 'done', 'status' => 'ready']
                : array_filter(['preview_key' => $d['key'], 'thumbnail_key' => $d['thumbnail_key'] ?? null, 'render_status' => 'done', 'status' => 'ready'])),
            'failed' => $clip->update(['render_status' => 'failed', 'quality' => array_merge($clip->quality ?? [], ['render_error' => $d['error']])]),
        };

        return response()->json(['ok' => true]);
    }
}
