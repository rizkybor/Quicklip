<?php

namespace App\Http\Controllers;

use App\Http\Resources\ClipResource;
use App\Models\Clip;
use App\Models\SourceVideo;
use App\Services\Media;
use App\Services\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ClipController extends Controller
{
    public function index(SourceVideo $video)
    {
        $this->ensureOwned($video);

        return ClipResource::collection(
            $video->clips()->with('publications.channel')->orderByDesc('manual')->orderByDesc('viral_score')->get()
                ->each(fn ($c) => $c->setRelation('video', $video))
        );
    }

    /** Clip manual: kreator menentukan sendiri titik mulai & akhir dari video yang sudah disiapkan. */
    public function store(Request $request, SourceVideo $video, Pipeline $pipeline)
    {
        $this->ensureOwned($video);
        abort_unless($video->status === 'ready' && $video->proxy_key, 409,
            'Siapkan video dulu: klik Proses lalu pilih "Manual" (atau proses otomatis).');
        $data = $request->validate([
            'start_ms' => ['required', 'integer', 'min:0'],
            'end_ms' => ['required', 'integer', 'gt:start_ms', 'max:'.$video->duration_sec * 1000],
            'title' => ['nullable', 'string', 'max:100'],
        ]);
        $length = $data['end_ms'] - $data['start_ms'];
        abort_if($length < 5000 || $length > 180000, 422, 'Durasi clip harus 5 detik sampai 3 menit.');

        $ws = $this->workspace();
        $lastJob = $video->jobs()->latest()->first();
        $sports = ($lastJob?->settings['content_type'] ?? null) === 'sports';
        $words = collect($video->transcript?->words ?? [])
            ->filter(fn ($w) => $w['s'] >= $data['start_ms'] && $w['e'] <= $data['end_ms'])->pluck('w');

        $clip = Clip::create([
            'workspace_id' => $ws->id,
            'source_video_id' => $video->id,
            'processing_job_id' => $lastJob?->id,
            'manual' => true,
            'rank' => (int) $video->clips()->max('rank') + 1,
            'start_ms' => $data['start_ms'],
            'end_ms' => $data['end_ms'],
            'viral_score' => 0,
            'hook' => Str::limit($words->take(12)->implode(' '), 120) ?: 'Clip manual',
            'reason' => 'Dipilih manual oleh kreator.',
            'standalone_context' => true,
            'title' => $data['title'] ?? null,
            'description' => $video->withCredit(null),
            'hashtags' => ['#Shorts'],
            'title_options' => [],
            'caption_template' => $lastJob?->settings['caption_template'] ?? $ws->brandKit?->caption_template ?? 'bold_pop',
            'caption_style' => ['position' => 'bottom', 'uppercase' => false, 'emoji' => false],
            'crop' => $sports ? ['mode' => 'fit', 'x' => 0.5] : ['mode' => 'center', 'x' => 0.5],
            'source_credit' => $video->origin === 'youtube',
            'channel_watermark' => $ws->watermark_text && $ws->watermark_default,
            'quality' => [],
            'status' => 'candidate',
            'render_status' => 'queued',
        ]);
        $pipeline->dispatchRender($clip, 'preview');

        return (new ClipResource($clip->load(['video.transcript', 'publications.channel'])))->response()->setStatusCode(201);
    }

    public function show(Clip $clip)
    {
        $this->ensureOwned($clip);

        return new ClipResource($clip->load(['video.transcript', 'publications.channel']));
    }

    /** FR-EDIT-01/02: trim, caption, template, metadata. Tidak memotong kredit (FR-EDIT-03). */
    public function update(Request $request, Clip $clip, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        $durationMs = $clip->video->duration_sec * 1000;

        $data = $request->validate([
            'start_ms' => ['sometimes', 'integer', 'min:0'],
            'end_ms' => ['sometimes', 'integer', 'max:'.$durationMs],
            'caption_template' => ['sometimes', Rule::in(Clip::TEMPLATES)],
            'caption_style' => ['sometimes', 'array'],
            'caption_style.position' => ['sometimes', 'in:top,middle,bottom'],
            'caption_style.uppercase' => ['sometimes', 'boolean'],
            'caption_style.emoji' => ['sometimes', 'boolean'],
            'caption_overrides' => ['sometimes', 'array'],
            'caption_language' => ['sometimes', 'in:source,id'],
            'caption_overrides.*' => ['nullable', 'string', 'max:40'],
            'crop' => ['sometimes', 'array'],
            'crop.x' => ['sometimes', 'numeric', 'between:0,1'],
            'crop.mode' => ['sometimes', 'in:center,manual,face,fit'],
            'title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'hashtags' => ['sometimes', 'array', 'max:15'],
            'hashtags.*' => ['string', 'max:40'],
            'source_credit' => ['sometimes', 'boolean'],
            'channel_watermark' => ['sometimes', 'boolean'],
            // Backsound opsional: null = tanpa musik.
            'music_track_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('music_tracks', 'id')->where('workspace_id', $clip->workspace_id)],
            'music_volume' => ['sometimes', 'integer', 'between:0,100'],
            'source_volume' => ['sometimes', 'integer', 'between:0,100'],
            'music_offset_ms' => ['sometimes', 'integer', 'min:0'],
        ], [
            'music_track_id.exists' => 'Backsound tidak ditemukan di pustaka workspace ini.',
        ]);
        if (array_key_exists('description', $data)) {
            $data['description'] = $clip->video->withCredit($data['description']);
        }

        $start = $data['start_ms'] ?? $clip->start_ms;
        $end = $data['end_ms'] ?? $clip->end_ms;
        abort_if($end - $start < 5000 || $end - $start > 180000, 422, 'Durasi clip harus 5 detik sampai 3 menit.');

        if (isset($data['hashtags'])) {
            $data['hashtags'] = collect($data['hashtags'])->map(fn ($t) => '#'.ltrim(Str::of($t)->replace(' ', '')->toString(), '#'))->unique()->values()->all();
        }
        foreach (['caption_style', 'crop'] as $merge) {
            if (isset($data[$merge])) {
                $data[$merge] = array_merge($clip->{$merge} ?? [], $data[$merge]);
            }
        }
        if (isset($data['caption_overrides'])) {
            $data['caption_overrides'] = collect(array_merge($clip->caption_overrides ?? [], $data['caption_overrides']))
                ->reject(fn ($v) => $v === null || $v === '')->all();
        }

        $visual = array_intersect_key($data, array_flip(['start_ms', 'end_ms', 'caption_template', 'caption_style', 'caption_overrides', 'caption_language', 'crop', 'source_credit', 'channel_watermark', 'music_track_id', 'music_volume', 'source_volume', 'music_offset_ms']));
        if (($data['caption_language'] ?? null) === 'id' && empty($clip->translated_words)) {
            abort(409, 'Terjemahan belum ada. Klik "Terjemahkan" dulu.');
        }
        $clip->fill($data);
        $visualChanged = $visual && $clip->isDirty(array_keys($visual));
        $clip->edited = $clip->edited || $clip->isDirty();
        if ($visualChanged) {
            $clip->final_stale = true;
            $clip->render_status = 'queued';
        }
        $clip->save();

        if ($visualChanged) {
            $pipeline->dispatchRender($clip, 'preview');
        }

        return new ClipResource($clip->load(['video.transcript', 'publications.channel']));
    }

    public function destroy(Clip $clip)
    {
        $this->ensureOwned($clip);
        abort_if($clip->publications()->exists(), 409, 'Clip sudah punya riwayat publish.');
        $clip->delete();

        return response()->noContent();
    }

    /** Terjemahkan caption clip ke Bahasa Indonesia (dikerjakan worker, satu panggilan Claude). */
    public function translate(Clip $clip, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        abort_if($clip->translation_status === 'pending', 409, 'Terjemahan sedang diproses.');
        abort_if(empty($clip->load('video.transcript')->sourceWords()), 422, 'Clip ini tidak punya ucapan untuk diterjemahkan.');

        $clip->update(['translation_status' => 'pending', 'translation_error' => null]);
        $pipeline->dispatchTranslate($clip);

        return new ClipResource($clip->load(['video.transcript', 'publications.channel']));
    }

    /** Render final 1080×1920 on-demand (saat download/publish). */
    public function render(Clip $clip, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);

        if ($clip->final_key && ! $clip->final_stale) {
            return new ClipResource($clip);
        }
        if ($clip->render_status !== 'rendering') {
            $clip->update(['render_status' => 'queued']);
            $pipeline->dispatchRender($clip, 'final');
        }

        return (new ClipResource($clip))->response()->setStatusCode(202);
    }

    public function download(Clip $clip)
    {
        $this->ensureOwned($clip);
        abort_unless($clip->final_key && ! $clip->final_stale, 409, 'Render final belum siap.');

        $name = Str::slug($clip->title ?: $clip->hook, '-', 'id');
        $name = Str::limit($name, 60, '').'.mp4';

        return response()->json(['url' => Media::url($clip->final_key, 15, $name)]);
    }

    /** FR-PUB-04: file SRT dari transkrip (dengan edit caption user). */
    public function srt(Clip $clip)
    {
        $this->ensureOwned($clip);
        $clip->load('video.transcript');

        $fmt = fn (int $ms) => sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms % 3600000, 60000), intdiv($ms % 60000, 1000), $ms % 1000);
        $lines = [];
        foreach (array_chunk($clip->words(), 6) as $n => $chunk) {
            $s = $chunk[0]['s'] - $clip->start_ms;
            $e = end($chunk)['e'] - $clip->start_ms;
            $lines[] = ($n + 1)."\n".$fmt($s).' --> '.$fmt($e)."\n".implode(' ', array_column($chunk, 'w'))."\n";
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'application/x-subrip; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="clip-'.$clip->rank.'.srt"',
        ]);
    }
}
