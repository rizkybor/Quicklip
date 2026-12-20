<?php

namespace App\Http\Controllers\Internal;

use App\Models\Clip;
use App\Models\JobStep;
use App\Models\ProcessingJob;
use App\Models\SourceVideo;
use App\Models\Transcript;
use App\Services\CreditService;
use App\Services\DescriptionTemplates;
use App\Services\Media;
use App\Services\Pipeline;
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
            'ai' => $job->workspace?->aiConfig(),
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
                // Transkrip boleh kosong: laga tanpa komentator & clip manual tetap diproses (gol dari energi audio).
                $d = $request->validate(['language' => ['nullable', 'string', 'max:8'], 'words' => ['present', 'array'], 'speakers' => ['array']]);
                $d['language'] = $d['language'] ?: 'und'; // tanpa ucapan: bahasa tidak terdeteksi
                Transcript::updateOrCreate(['source_video_id' => $video->id], $d + ['speakers' => []]);
                break;

            case 'clips':
                $d = $request->validate(['clips' => ['present', 'array']]);
                DB::transaction(function () use ($job, $video, $d) {
                    // Job ulang untuk video yang sama mengganti kandidat yang belum pernah dipublish.
                    // Clip manual buatan kreator tidak ikut diganti.
                    $video->clips()->whereDoesntHave('publications')->where('manual', false)->forceDelete();
                    foreach ($d['clips'] as $i => $c) {
                        Clip::create([
                            'id' => $c['id'] ?? null,
                            'workspace_id' => $job->workspace_id,
                            'source_video_id' => $video->id,
                            'processing_job_id' => $job->id,
                            'rank' => $i + 1 + (int) $video->clips()->where('manual', true)->max('rank'),
                            'start_ms' => $c['start_ms'],
                            'end_ms' => min($c['end_ms'], $c['start_ms'] + Clip::MAX_MS),
                            'viral_score' => $c['viral_score'],
                            'hook' => $c['hook'],
                            'reason' => $c['reason'] ?? null,
                            'standalone_context' => $c['standalone_context'] ?? true,
                            'title' => $c['title'] ?? null,
                            'description' => $video->withCredit($c['description'] ?? null),
                            'summary' => $c['description'] ?? null,
                            'hashtags' => $c['hashtags'] ?? [],
                            'title_options' => $c['title_options'] ?? [],
                            'caption_template' => $job->settings['caption_template'] ?? 'bold_pop',
                            'caption_style' => ['position' => 'bottom', 'uppercase' => false, 'emoji' => false],
                            'crop' => $c['crop'] ?? Clip::DEFAULT_CROP,
                            'source_credit' => $video->isImported(),
                            'channel_watermark' => $video->workspace->watermark_text && $video->workspace->watermark_default,
                            'quality' => $c['quality'] ?? [],
                            'translated_words' => $c['translated_words'] ?? null,
                            'caption_language' => ! empty($c['translated_words']) ? 'id' : 'source',
                            'translation_status' => $c['translation_status'] ?? null,
                            'translation_error' => isset($c['translation_error']) ? mb_substr($c['translation_error'], 0, 300) : null,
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

    private function translationEvent(Request $request, Clip $clip)
    {
        if ($request->input('type') === 'translation_failed') {
            $clip->update(['translation_status' => 'failed', 'translation_error' => mb_substr((string) $request->input('error'), 0, 300)]);

            return response()->json(['ok' => true]);
        }
        $d = $request->validate([
            'words' => ['required', 'array', 'min:1'],
            'words.*.w' => ['required', 'string', 'max:60'],
            'words.*.s' => ['required', 'integer', 'min:0'],
            'words.*.e' => ['required', 'integer', 'min:0'],
        ]);
        // Edit caption lama untuk terjemahan sebelumnya tidak berlaku lagi.
        $overrides = collect($clip->caption_overrides ?? [])->reject(fn ($v, $k) => str_starts_with((string) $k, 't'))->all();
        $clip->update([
            'translated_words' => array_map(fn ($w) => ['w' => $w['w'], 's' => $w['s'], 'e' => $w['e']], $d['words']),
            'translated_from' => $clip->sourceFingerprint(),
            'caption_language' => 'id',
            'caption_overrides' => $overrides,
            'translation_status' => 'done',
            'translation_error' => null,
            'final_stale' => true,
            'render_status' => 'queued',
        ]);
        app(Pipeline::class)->dispatchRender($clip, 'preview');

        return response()->json(['ok' => true]);
    }

    /**
     * Hasil deskripsi otomatis. Diabaikan bila kreator sudah mengubah deskripsinya sendiri
     * selama proses berjalan (status tidak lagi "processing").
     */
    private function coverEvent(Request $request, Clip $clip, Pipeline $pipeline)
    {
        $d = $request->validate([
            'type' => ['required', 'in:cover_done,cover_failed'],
            'key' => ['required_if:type,cover_done', 'nullable', 'string', 'max:255'],
            'error' => ['nullable', 'string'],
        ]);
        if ($clip->cover_status !== 'processing') {
            return response()->json(['ok' => true, 'ignored' => true]);
        }
        if ($d['type'] === 'cover_failed') {
            $clip->update(['cover_status' => 'failed', 'cover_error' => mb_substr((string) ($d['error'] ?? 'Thumbnail gagal dibuat.'), 0, 300)]);

            return response()->json(['ok' => true]);
        }
        $clip->fill(['cover_key' => $d['key'], 'cover_status' => 'done', 'cover_error' => null]);
        if ($clip->cover_intro_ms > 0) {
            // Thumbnail di awal video ikut berganti: lepas bila rasionya bukan lagi rasio clip, lalu render ulang.
            if (! $clip->hasClipShapedCover()) {
                $clip->cover_intro_ms = 0;
            }
            $queued = $clip->render_status === 'queued';
            $clip->fill(['final_stale' => true, 'render_status' => 'queued'])->save();
            if (! $queued) {
                $pipeline->dispatchRender($clip, 'preview');
            }

            return response()->json(['ok' => true]);
        }
        $clip->save();

        return response()->json(['ok' => true]);
    }

    private function describeEvent(Request $request, Clip $clip)
    {
        $d = $request->validate([
            'type' => ['required', 'in:described,describe_failed'],
            'description' => ['required_if:type,described', 'nullable', 'string', 'max:4500'],
            'summary' => ['nullable', 'string', 'max:600'],
            'hashtags' => ['nullable', 'array', 'max:8'],
            'hashtags.*' => ['string', 'max:40'],
            'error' => ['nullable', 'string'],
        ]);
        if ($clip->description_status !== 'processing') {
            return response()->json(['ok' => true, 'ignored' => true]);
        }
        if ($d['type'] === 'describe_failed') {
            // Deskripsi dari template sudah terisi; cukup catat kenapa AI tidak dipakai.
            $clip->update(['description_status' => 'done', 'description_error' => mb_substr((string) ($d['error'] ?? ''), 0, 300) ?: null]);

            return response()->json(['ok' => true]);
        }
        $hashtags = collect([...($clip->hashtags ?? []), ...($d['hashtags'] ?? [])])
            ->map(fn ($t) => '#'.ltrim(str_replace(' ', '', $t), '#'))
            ->unique(fn ($t) => mb_strtolower($t))->take(6)->values()->all();
        $clip->update([
            'description' => $clip->video->withCredit($d['description']),
            'summary' => $clip->summary ?: ($d['summary'] ?? null),
            'hashtags' => $hashtags,
            'description_status' => 'done',
            'description_source' => 'ai',
            'description_error' => null,
        ]);

        return response()->json(['ok' => true]);
    }

    private function dubEvent(Request $request, Clip $clip)
    {
        if ($request->input('type') === 'dub_failed') {
            $clip->update(['dub_status' => 'failed', 'dub_error' => mb_substr((string) $request->input('error'), 0, 300)]);

            return response()->json(['ok' => true]);
        }
        $d = $request->validate([
            'language' => ['required', 'string', 'max:8'],
            'words' => ['required', 'array', 'min:1'],
            'words.*.w' => ['required', 'string', 'max:60'],
            'words.*.s' => ['required', 'integer', 'min:0'],
            'words.*.e' => ['required', 'integer', 'min:0'],
            'words.*.c' => ['nullable', 'numeric', 'between:0,1'],
            'warning' => ['nullable', 'string', 'max:300'],
            'translated_words' => ['nullable', 'array'],
            'translated_words.*.w' => ['required', 'string', 'max:60'],
            'translated_words.*.s' => ['required', 'integer', 'min:0'],
            'translated_words.*.e' => ['required', 'integer', 'min:0'],
        ]);
        $clean = fn (?array $ws) => $ws ? array_map(fn ($w) => ['w' => $w['w'], 's' => $w['s'], 'e' => $w['e'], 'c' => $w['c'] ?? 1], $ws) : null;
        $clip->update([
            'dub_words' => $clean($d['words']),
            'dub_translated_words' => $clean($d['translated_words'] ?? null),
            'dub_language' => $d['language'],
            'dub_status' => 'done',
            'dub_error' => $d['warning'] ?? null, // mis. terjemahan gagal: caption memakai bahasa rekaman
            'dub_enabled' => true,
            'caption_language' => 'dub',
            'final_stale' => true,
            'render_status' => 'queued',
        ]);
        app(Pipeline::class)->dispatchRender($clip, 'preview');

        return response()->json(['ok' => true]);
    }

    public function clipContext(Clip $clip)
    {
        $video = $clip->video()->with('transcript')->first();
        $ws = $clip->workspace()->with(['plan', 'brandKit'])->first();

        return response()->json([
            'clip' => $clip->only(['id', 'rank', 'start_ms', 'end_ms', 'caption_template', 'caption_style', 'crop', 'final_key', 'preview_key']) + ['segments' => $clip->segmentList(), 'output' => $clip->outputFormat()],
            'words' => $clip->setRelation('video', $video)->words(),
            'source_words' => $clip->sourceWords(),
            'language' => $video->transcript?->language,
            'title' => $video->title,
            'video' => $video->only(['id', 'storage_key', 'proxy_key', 'width', 'height', 'duration_sec']) + ['dir' => $video->dir()],
            'render' => [
                'watermark' => (bool) $ws->plan->feature('watermark'),
                'max_height' => (int) $ws->plan->feature('max_height', 1920),
                'brand' => $ws->brandKit?->only(['font', 'colors', 'caption_template']),
                'source_credit' => $clip->source_credit ? $video->sourceCredit()['overlay'] ?? null : null,
                'channel_watermark' => $clip->channel_watermark ? $ws->watermark_text : null,
                'channel_watermark_style' => $ws->watermarkStyle(),
                'music' => ($track = $clip->musicTrack) ? [
                    'key' => $track->storage_key,
                    'volume' => $clip->music_volume,
                    'offset_ms' => $clip->music_offset_ms % max(1000, $track->duration_sec * 1000),
                ] : null,
                'source_volume' => $clip->source_volume,
                // Thumbnail ditampilkan menutupi awal video selama ms ini.
                'cover_intro' => $clip->cover_intro_ms > 0 && $clip->hasClipShapedCover()
                    ? ['key' => $clip->cover_key, 'ms' => $clip->cover_intro_ms] : null,
                'dub' => $clip->dub_enabled && $clip->hasDub() ? [
                    'key' => $clip->dub_key,
                    'offset_ms' => $clip->dub_offset_ms,
                    'source_volume' => $clip->dub_source_volume,
                ] : null,
            ],
            // Untuk job transkripsi dubbing.
            'dub_job' => $clip->dub_key ? [
                'key' => $clip->dub_key,
                'language' => $clip->dub_language,
                // Ejaan nama (pemain, merek) dari kosakata workspace + kata kunci niche video.
                'vocabulary' => array_values(array_unique(array_merge($ws->custom_vocabulary ?? [], $video->niche['keywords'] ?? []))),
            ] : null,
            // Untuk deskripsi otomatis: metadata clip + niche + variabel template.
            'describe' => [
                'title' => $clip->title,
                'hook' => $clip->hook,
                'summary' => $clip->summary,
                'hashtags' => $clip->hashtags ?? [],
                'niche' => $video->niche ? collect($video->niche)->only(['niche', 'sub_niche', 'audience', 'keywords'])->all() : null,
                'source_channel' => $video->source_channel_title,
                'vars' => app(DescriptionTemplates::class)->variablesFor($clip),
            ],
            // Untuk job thumbnail: pengaturan + waktu frame di video sumber.
            'cover' => $clip->cover_settings ? $clip->cover_settings + [
                'source_ms' => $clip->sourceTimeAt((int) ($clip->cover_settings['at_ms'] ?? 0)),
            ] : null,
            'ai' => $ws->aiConfig(),
            'media_root' => Media::path(''),
        ]);
    }

    /**
     * Konteks hemat token untuk analisis niche: judul, cuplikan transkrip yang tersebar,
     * dan maksimal 8 clip teratas.
     */
    public function nicheContext(SourceVideo $video)
    {
        $words = $video->transcript?->words ?? [];
        $sample = [];
        $windows = 6;
        $span = 40;
        if (count($words) > 0) {
            $step = max(1, intdiv(count($words), $windows));
            for ($i = 0; $i < $windows && $i * $step < count($words); $i++) {
                $sample[] = collect(array_slice($words, $i * $step, $span))->pluck('w')->implode(' ');
            }
        }
        $clips = $video->clips()->with('video.transcript')
            ->orderByDesc('manual')->orderByDesc('viral_score')->limit(8)->get()
            ->map(fn (Clip $c) => [
                'id' => $c->id,
                'hook' => $c->hook,
                'title' => $c->title,
                'summary' => $c->summary,
                'hashtags' => $c->hashtags ?? [],
                'text' => mb_substr(collect($c->sourceWords())->pluck('w')->implode(' '), 0, 300),
            ]);

        return response()->json([
            'video' => $video->only(['id', 'title', 'source_channel_title', 'origin']),
            'language' => $video->transcript?->language,
            'content_type' => $video->latestJob?->settings['content_type'] ?? null,
            'vocabulary' => $video->workspace->custom_vocabulary ?? [],
            'ai' => $video->workspace->aiConfig(),
            'transcript_sample' => mb_substr(implode(' … ', $sample), 0, 1600),
            'clips' => $clips,
        ]);
    }

    public function nicheEvent(Request $request, SourceVideo $video)
    {
        if ($request->input('type') === 'niche_failed') {
            $video->update(['niche_status' => 'failed', 'niche_error' => mb_substr((string) $request->input('error'), 0, 300)]);

            return response()->json(['ok' => true]);
        }
        $d = $request->validate([
            'type' => ['required', 'in:niche_done'],
            'mode' => ['required', 'in:ai,local'],
            'niche' => ['required', 'array'],
            'niche.niche' => ['required', 'string', 'max:80'],
            'niche.sub_niche' => ['nullable', 'string', 'max:120'],
            'niche.audience' => ['nullable', 'string', 'max:300'],
            'niche.why' => ['nullable', 'string', 'max:500'],
            'niche.keywords' => ['array', 'max:12'],
            'niche.keywords.*' => ['string', 'max:60'],
            'niche.hashtags' => ['array', 'max:8'],
            'niche.hashtags.*' => ['string', 'max:40'],
            'niche.title_formulas' => ['array', 'max:6'],
            'niche.title_formulas.*.pattern' => ['required', 'string', 'max:120'],
            'niche.title_formulas.*.example' => ['required', 'string', 'max:100'],
            'clip_titles' => ['array'],
            'clip_titles.*' => ['array', 'max:5'],
            'clip_titles.*.*.style' => ['required', 'string', 'max:30'],
            'clip_titles.*.*.title' => ['required', 'string', 'max:100'],
        ]);
        $ids = $video->clips()->pluck('id')->all();
        $video->update([
            'niche' => $d['niche'] + [
                'clip_titles' => array_intersect_key($d['clip_titles'] ?? [], array_flip($ids)),
                'source' => $d['mode'],
                'generated_at' => now()->toIso8601String(),
            ],
            'niche_status' => 'done',
            'niche_error' => null,
        ]);

        return response()->json(['ok' => true]);
    }

    public function clipEvent(Request $request, Clip $clip, Pipeline $pipeline)
    {
        if (in_array($request->input('type'), ['translated', 'translation_failed'], true)) {
            return $this->translationEvent($request, $clip);
        }
        if (in_array($request->input('type'), ['dub_transcribed', 'dub_failed'], true)) {
            return $this->dubEvent($request, $clip);
        }
        if (in_array($request->input('type'), ['described', 'describe_failed'], true)) {
            return $this->describeEvent($request, $clip);
        }
        if (in_array($request->input('type'), ['cover_done', 'cover_failed'], true)) {
            return $this->coverEvent($request, $clip, $pipeline);
        }
        $d = $request->validate([
            'type' => ['required', 'in:rendering,progress,rendered,failed'],
            'quality' => ['required', 'in:preview,final'],
            'progress' => ['required_if:type,progress', 'integer', 'between:0,100'],
            'key' => ['nullable', 'string'],
            'thumbnail_key' => ['nullable', 'string'],
            'error' => ['nullable', 'string'],
        ]);

        match ($d['type']) {
            'rendering' => $clip->update(['render_status' => 'rendering', 'render_progress' => 0]),
            // Progres hanya berarti selama render berjalan (pesan terlambat setelah selesai diabaikan).
            'progress' => $clip->render_status === 'rendering' ? $clip->update(['render_progress' => $d['progress']]) : null,
            'rendered' => $clip->update($d['quality'] === 'final'
                ? ['final_key' => $d['key'], 'final_stale' => false, 'render_status' => 'done', 'render_progress' => 100, 'status' => 'ready']
                : array_filter(['preview_key' => $d['key'], 'thumbnail_key' => $d['thumbnail_key'] ?? null, 'render_status' => 'done', 'render_progress' => 100, 'status' => 'ready'])),
            'failed' => $clip->update(['render_status' => 'failed', 'quality' => array_merge($clip->quality ?? [], ['render_error' => $d['error']])]),
        };

        return response()->json(['ok' => true]);
    }
}
