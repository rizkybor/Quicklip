<?php

namespace App\Http\Controllers;

use App\Http\Resources\ClipResource;
use App\Models\Clip;
use App\Models\SourceVideo;
use App\Services\DescriptionTemplates;
use App\Services\Media;
use App\Services\MediaProbe;
use App\Services\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class ClipController extends Controller
{
    private const MAX_SEGMENTS = 20;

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
        abort_if($length < 5000 || $length > Clip::MAX_MS, 422, 'Durasi clip harus 5 detik sampai 3 menit.');

        $ws = $this->workspace();
        $lastJob = $video->jobs()->latest()->first();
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
            'crop' => Clip::DEFAULT_CROP,
            'source_credit' => $video->isImported(),
            'channel_watermark' => $ws->watermark_text && $ws->watermark_default,
            'quality' => [],
            'status' => 'candidate',
            'render_status' => 'queued',
        ]);
        $pipeline->dispatchRender($clip, 'preview');
        $this->autoDescribe($clip, $pipeline);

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
            // Clip gabungan: urutan & isi potongan bisa diubah (hapus / pindah urutan).
            'segments' => ['sometimes', 'array', 'min:2', 'max:'.self::MAX_SEGMENTS],
            'segments.*.start_ms' => ['required', 'integer', 'min:0'],
            'segments.*.end_ms' => ['required', 'integer', 'max:'.$durationMs],
            'caption_template' => ['sometimes', Rule::in(Clip::TEMPLATES)],
            'caption_style' => ['sometimes', 'array'],
            'caption_style.position' => ['sometimes', 'in:top,middle,bottom'],
            'caption_style.uppercase' => ['sometimes', 'boolean'],
            'caption_style.emoji' => ['sometimes', 'boolean'],
            'caption_overrides' => ['sometimes', 'array'],
            'caption_language' => ['sometimes', 'in:source,id,dub'],
            'dub_enabled' => ['sometimes', 'boolean'],
            'dub_offset_ms' => ['sometimes', 'integer', 'min:0', 'max:'.Clip::MAX_MS],
            'dub_source_volume' => ['sometimes', 'integer', 'between:0,100'],
            'caption_overrides.*' => ['nullable', 'string', 'max:80'],
            'crop' => ['sometimes', 'array'],
            'crop.x' => ['sometimes', 'numeric', 'between:0,1'],
            'crop.mode' => ['sometimes', 'in:center,manual,face,fit'],
            'crop.y' => ['sometimes', 'numeric', 'between:0,1'],
            'crop.zoom' => ['sometimes', 'numeric', 'between:1,3'],
            'crop.bg' => ['sometimes', 'in:blur,black'],
            // Filter warna video (sama dengan efek foto thumbnail) atau gaya gambar Kartun/Sketsa.
            'crop.filter' => ['sometimes', Rule::in(array_keys(Clip::videoFilters()))],
            'output' => ['sometimes', 'array'],
            'output.preset' => ['required_with:output', Rule::in([...collect(config('quicklip.output_presets'))->pluck('id'), 'custom'])],
            'output.width' => ['exclude_unless:output.preset,custom', 'required', 'integer', 'between:240,3840', 'multiple_of:2'],
            'output.height' => ['exclude_unless:output.preset,custom', 'required', 'integer', 'between:240,3840', 'multiple_of:2'],
            'title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'hashtags' => ['sometimes', 'array', 'max:15'],
            'hashtags.*' => ['string', 'max:40'],
            'source_credit' => ['sometimes', 'boolean'],
            'channel_watermark' => ['sometimes', 'boolean'],
            // Thumbnail di awal video: 0 = tidak, 40 = satu frame.
            'cover_intro_ms' => ['sometimes', 'integer', Rule::in(Clip::COVER_INTRO_OPTIONS)],
            // Backsound opsional: null = tanpa musik.
            'music_track_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('music_tracks', 'id')->where('workspace_id', $clip->workspace_id)],
            'music_volume' => ['sometimes', 'integer', 'between:0,100'],
            'source_volume' => ['sometimes', 'integer', 'between:0,100'],
            'music_offset_ms' => ['sometimes', 'integer', 'min:0'],
        ], [
            'music_track_id.exists' => 'Backsound tidak ditemukan di pustaka workspace ini.',
        ]);
        if (isset($data['output'])) {
            $data['output'] = $data['output']['preset'] === 'custom'
                ? ['preset' => 'custom', 'width' => (int) $data['output']['width'], 'height' => (int) $data['output']['height']]
                : ['preset' => $data['output']['preset']];
            abort_if($data['output']['preset'] === 'custom' && max($data['output']['width'], $data['output']['height']) / min($data['output']['width'], $data['output']['height']) > 3,
                422, 'Rasio custom maksimal 3:1.');
        }
        abort_if(($data['cover_intro_ms'] ?? 0) > 0 && ! $clip->hasClipShapedCover(), 422,
            'Buat thumbnail dengan ukuran "Sesuai clip" dulu sebelum memasangnya di awal video.');
        if (array_key_exists('description', $data)) {
            $data['description'] = $clip->video->withCredit($data['description']);
            // Kreator mengubah deskripsi sendiri: hasil otomatis yang masih diproses tidak lagi menimpanya.
            if ($data['description'] !== $clip->description) {
                $data['description_source'] = 'manual';
                $data['description_status'] = $clip->description_status === 'processing' ? null : $clip->description_status;
            }
        }

        if ($clip->isMerged() || isset($data['segments'])) {
            abort_if(isset($data['start_ms']) || isset($data['end_ms']), 422, 'Clip gabungan diatur lewat daftar potongannya.');
            if (isset($data['segments'])) {
                $data['segments'] = $this->cleanSegments($data['segments']);
                $data['start_ms'] = $data['segments'][0]['start_ms'];
                $data['end_ms'] = end($data['segments'])['end_ms'];
            }
            $total = array_sum(array_map(fn ($s) => $s['end_ms'] - $s['start_ms'], $data['segments'] ?? $clip->segmentList()));
        } else {
            $total = ($data['end_ms'] ?? $clip->end_ms) - ($data['start_ms'] ?? $clip->start_ms);
        }
        abort_if($total < 5000 || $total > Clip::MAX_MS, 422, 'Durasi clip harus 5 detik sampai 3 menit.');

        if (isset($data['hashtags'])) {
            $data['hashtags'] = collect($data['hashtags'])->map(fn ($t) => '#'.ltrim(Str::of($t)->replace(' ', '')->toString(), '#'))->unique()->values()->all();
        }
        foreach (['caption_style', 'crop'] as $merge) {
            if (isset($data[$merge])) {
                $data[$merge] = array_merge($clip->{$merge} ?? [], $data[$merge]);
            }
        }
        if (isset($data['caption_overrides'])) {
            // `+` (bukan array_merge) supaya indeks kata angka ("2") tidak dinomori ulang ke kata lain.
            $data['caption_overrides'] = collect($data['caption_overrides'] + ($clip->caption_overrides ?? []))
                ->reject(fn ($v) => $v === null || $v === '')->all();
        }

        $needsDub = ($data['caption_language'] ?? null) === 'dub' || ($data['dub_enabled'] ?? false);
        abort_if($needsDub && ! $clip->hasDub(), 409, 'Rekaman dubbing belum siap. Unggah file dubbing dulu.');
        if (($data['dub_enabled'] ?? null) === false && ($data['caption_language'] ?? $clip->caption_language) === 'dub') {
            $data['caption_language'] = 'source'; // dubbing dimatikan → caption kembali ke ucapan asli
        }

        $visual = array_intersect_key($data, array_flip(['dub_enabled', 'dub_offset_ms', 'dub_source_volume', 'start_ms', 'end_ms', 'segments', 'caption_template', 'caption_style', 'caption_overrides', 'caption_language', 'crop', 'source_credit', 'channel_watermark', 'music_track_id', 'music_volume', 'source_volume', 'music_offset_ms', 'output', 'cover_intro_ms']));
        if (($data['caption_language'] ?? null) === 'id' && empty($clip->translated_words)) {
            abort(409, 'Terjemahan belum ada. Klik "Terjemahkan" dulu.');
        }
        $clip->fill($data);
        $visualChanged = $visual && $clip->isDirty(array_keys($visual));
        $clip->edited = $clip->edited || $clip->isDirty();
        // Preview yang masih antre akan membaca pengaturan terbaru saat dikerjakan: tidak perlu antre lagi.
        $alreadyQueued = $clip->getOriginal('render_status') === 'queued';
        if ($visualChanged) {
            $clip->final_stale = true;
            $clip->render_status = 'queued';
        }
        $clip->save();

        if ($visualChanged && ! $alreadyQueued) {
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
    /**
     * Isi deskripsi otomatis mengikuti template pilihan: langsung diisi dari template, lalu worker
     * meminta Claude menulis ulang yang lebih natural bila tersambung.
     */
    public function describe(Request $request, Clip $clip, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        $data = $request->validate(['template_id' => ['nullable', 'string', 'max:64']]);
        abort_if($clip->description_status === 'processing', 409, 'Deskripsi sedang dibuat.');
        $template = app(DescriptionTemplates::class)->find($clip->workspace, $data['template_id'] ?? null);
        abort_unless($template, 422, 'Template deskripsi tidak ditemukan.');

        $this->autoDescribe($clip, $pipeline, $template);

        return new ClipResource($clip->load(['video.transcript', 'publications.channel']));
    }

    /**
     * @param  array{body: string}|null  $template
     */
    private function autoDescribe(Clip $clip, Pipeline $pipeline, ?array $template = null): void
    {
        $templates = app(DescriptionTemplates::class);
        $template ??= $templates->find($clip->workspace);
        if (! $template) {
            return;
        }
        $clip->update([
            'description' => $clip->video->withCredit($templates->fillFor($clip, $template)),
            'description_status' => 'processing',
            'description_source' => 'template',
            'description_error' => null,
        ]);
        $pipeline->dispatchDescribe($clip, $template['body']);
    }

    public function translate(Clip $clip, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        abort_if($clip->translation_status === 'pending', 409, 'Terjemahan sedang diproses.');
        abort_if(empty($clip->load('video.transcript')->sourceWords()), 422, 'Clip ini tidak punya ucapan untuk diterjemahkan.');

        $clip->update(['translation_status' => 'pending', 'translation_error' => null]);
        $pipeline->dispatchTranslate($clip);

        return new ClipResource($clip->load(['video.transcript', 'publications.channel']));
    }

    /**
     * Buat thumbnail: frame clip pada at_ms (waktu di clip) + teks judul dengan salah satu gaya.
     * Ukuran mengikuti saran YouTube: "clip" = rasio keluaran clip (Shorts 2160×3840),
     * "landscape" = 3840×2160 untuk video biasa, "square" = 2160×2160 untuk playlist podcast.
     */
    public function cover(Request $request, Clip $clip, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        $data = $request->validate([
            'at_ms' => ['required', 'integer', 'min:0'],
            'text' => ['nullable', 'string', 'max:80'],
            'style' => ['required', Rule::in(array_keys(Clip::COVER_STYLES))],
            'effect' => ['nullable', Rule::in(array_keys(Clip::COVER_EFFECTS))],
            'position' => ['required', 'in:top,middle,bottom'],
            'format' => ['required', 'in:clip,landscape,square'],
        ]);
        abort_if($clip->cover_status === 'processing', 409, 'Thumbnail sedang dibuat.');

        $data['at_ms'] = min($data['at_ms'], max(0, $clip->durationMs() - 40));
        $data['text'] = trim((string) preg_replace('/\s+/u', ' ', $data['text'] ?? ''));
        $data['effect'] ??= 'normal';
        $clip->update(['cover_settings' => $data, 'cover_status' => 'processing', 'cover_error' => null]);
        $pipeline->dispatchCover($clip);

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

    /**
     * Unggah rekaman dubbing untuk clip. Worker mentranskripsinya, menerjemahkan ke Bahasa Indonesia
     * bila rekaman berbahasa lain, lalu caption clip memakai teks dubbing itu.
     */
    public function dubUpload(Request $request, Clip $clip, MediaProbe $probe, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        $max = config('quicklip.dub.max_kb');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$max, 'extensions:'.implode(',', config('quicklip.dub.extensions'))],
            'language' => ['nullable', 'in:auto,id,en,ms,ar,ja,ko,zh,es,fr,de,pt'],
        ], [
            'file.max' => 'Ukuran file dubbing maksimal '.round($max / 1024).' MB.',
            'file.extensions' => 'Format dubbing: MP3, M4A, AAC, WAV, OGG, WEBM, atau MP4.',
        ]);
        abort_if($clip->dub_status === 'processing', 409, 'Rekaman dubbing sebelumnya masih diproses.');

        $file = $request->file('file');
        $key = $clip->video->dir().'/clips/'.$clip->id.'/dub-'.now()->timestamp.'.'.strtolower($file->getClientOriginalExtension());
        Media::disk()->putFileAs(dirname($key), $file, basename($key));
        try {
            $meta = $probe->probe(Media::path($key));
        } catch (RuntimeException) {
            $meta = ['has_audio' => false];
        }
        if (! ($meta['has_audio'] ?? false) || ($meta['duration_sec'] ?? 0) < 1) {
            Media::disk()->delete($key);
            abort(422, 'File ini tidak berisi audio yang bisa dibaca.');
        }

        if ($clip->dub_key && $clip->dub_key !== $key) {
            Media::disk()->delete($clip->dub_key);
        }
        $clip->update([
            'dub_key' => $key,
            'dub_name' => Str::limit($file->getClientOriginalName(), 160, ''),
            'dub_duration_ms' => (int) round($meta['duration_sec'] * 1000),
            'dub_status' => 'processing',
            'dub_error' => null,
            'dub_language' => ($data['language'] ?? 'auto') === 'auto' ? null : $data['language'],
            'dub_words' => null,
            'dub_translated_words' => null,
            'dub_enabled' => false,
            'caption_language' => $clip->caption_language === 'dub' ? 'source' : $clip->caption_language,
            'caption_overrides' => collect($clip->caption_overrides ?? [])->reject(fn ($v, $k) => str_starts_with((string) $k, 'd'))->all(),
        ]);
        $pipeline->dispatchDub($clip);

        return new ClipResource($clip->load(['video.transcript', 'publications.channel']));
    }

    /** Hapus rekaman dubbing; clip kembali memakai suara & caption asli. */
    public function dubDestroy(Clip $clip, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        if ($clip->dub_key) {
            Media::disk()->delete($clip->dub_key);
        }
        $wasAudible = $clip->dub_enabled;
        $clip->update([
            'dub_key' => null, 'dub_name' => null, 'dub_duration_ms' => null, 'dub_status' => null, 'dub_error' => null,
            'dub_language' => null, 'dub_words' => null, 'dub_translated_words' => null, 'dub_enabled' => false,
            'caption_language' => $clip->caption_language === 'dub' ? 'source' : $clip->caption_language,
        ]);
        if ($wasAudible) {
            $clip->update(['final_stale' => true, 'render_status' => 'queued']);
            $pipeline->dispatchRender($clip, 'preview');
        }

        return new ClipResource($clip->load(['video.transcript', 'publications.channel']));
    }

    /**
     * Gabungkan beberapa clip dari video yang sama menjadi satu clip baru (clip asal tetap ada).
     * Gaya caption, bingkai, watermark, dan backsound mengikuti clip pertama.
     */
    public function merge(Request $request, SourceVideo $video, Pipeline $pipeline)
    {
        $this->ensureOwned($video);
        $data = $request->validate([
            'clip_ids' => ['required', 'array', 'min:2', 'max:10'],
            'clip_ids.*' => ['required', 'uuid', 'distinct'],
            'title' => ['nullable', 'string', 'max:100'],
        ]);
        abort_unless($video->status === 'ready' && $video->proxy_key, 409, 'Video belum siap.');

        $found = $video->clips()->whereIn('id', $data['clip_ids'])->get()->keyBy('id');
        abort_if($found->count() !== count($data['clip_ids']), 422, 'Semua clip harus berasal dari video ini.');
        $sources = collect($data['clip_ids'])->map(fn ($id) => $found[$id]);

        $segments = $this->cleanSegments($sources->flatMap(fn (Clip $c) => $c->segmentList())->all());
        $total = array_sum(array_map(fn ($s) => $s['end_ms'] - $s['start_ms'], $segments));
        abort_if($total > Clip::MAX_MS, 422, 'Total durasi clip gabungan '.gmdate('i:s', intdiv($total, 1000)).'. Maksimal 3 menit untuk Shorts; kurangi clip yang dipilih.');
        abort_if($total < 5000, 422, 'Total durasi clip gabungan minimal 5 detik.');

        $first = $sources->first();
        $sources->each->setRelation('video', $video->load('transcript'));
        // Terjemahan ikut digabung hanya jika semua clip asal sudah punya terjemahan.
        $translated = $sources->every(fn (Clip $c) => ! empty($c->translated_words))
            ? $sources->flatMap(fn (Clip $c) => array_map(fn ($w) => ['w' => $w['w'], 's' => $w['s'], 'e' => $w['e']],
                array_filter($c->translatedWords(), fn ($w) => $c->covers($w['s'], $w['e']))))->sortBy('s')->values()->all()
            : null;
        $hashtags = $sources->flatMap(fn (Clip $c) => $c->hashtags ?? [])->unique(fn ($t) => mb_strtolower($t))->take(5)->values()->all();

        $clip = Clip::create([
            'workspace_id' => $video->workspace_id,
            'source_video_id' => $video->id,
            'processing_job_id' => $first->processing_job_id,
            'manual' => true,
            'rank' => (int) $video->clips()->max('rank') + 1,
            'start_ms' => $segments[0]['start_ms'],
            'end_ms' => end($segments)['end_ms'],
            'segments' => $segments,
            'viral_score' => (int) $sources->max('viral_score'),
            'hook' => $first->hook,
            'reason' => 'Gabungan '.$sources->count().' clip: '.$sources->map(fn (Clip $c) => '#'.$c->rank)->implode(', ').'.',
            'standalone_context' => true,
            'title' => $data['title'] ?? null,
            'summary' => $sources->pluck('summary')->filter()->implode(' ') ?: null,
            'description' => $video->withCredit($sources->pluck('summary')->filter()->implode(' ') ?: null),
            'hashtags' => $hashtags ?: ['#Shorts'],
            'title_options' => [],
            'caption_template' => $first->caption_template,
            'caption_style' => $first->caption_style ?? [],
            'caption_overrides' => $sources->reduce(fn ($acc, Clip $c) => $acc + collect($c->caption_overrides ?? [])
                ->filter(fn ($v, $k) => ctype_digit((string) $k))->all(), []),
            'caption_language' => $translated ? $first->caption_language : 'source',
            'translated_words' => $translated,
            'translation_status' => $translated ? 'done' : null,
            'crop' => $first->crop ?? Clip::DEFAULT_CROP,
            'output' => $first->output,
            'source_credit' => $first->source_credit,
            'channel_watermark' => $first->channel_watermark,
            'music_track_id' => $first->music_track_id,
            'music_volume' => $first->music_volume,
            'source_volume' => $first->source_volume,
            'music_offset_ms' => $first->music_offset_ms,
            'quality' => [],
            'status' => 'candidate',
            'render_status' => 'queued',
        ]);
        $pipeline->dispatchRender($clip, 'preview');
        $this->autoDescribe($clip, $pipeline);

        return (new ClipResource($clip->load(['video.transcript', 'publications.channel'])))->response()->setStatusCode(201);
    }

    /**
     * Rapikan potongan: buang yang < 1 dtk, gabungkan potongan bersebelahan yang bersambung.
     *
     * @param  array<int, array{start_ms: int, end_ms: int}>  $segments
     * @return list<array{start_ms: int, end_ms: int}>
     */
    private function cleanSegments(array $segments): array
    {
        $out = [];
        foreach ($segments as $seg) {
            $s = (int) $seg['start_ms'];
            $e = (int) $seg['end_ms'];
            abort_if($e - $s < 1000, 422, 'Setiap potongan minimal 1 detik.');
            $last = count($out) - 1;
            if ($last >= 0 && $s >= $out[$last]['start_ms'] && $s <= $out[$last]['end_ms'] + 50) {
                $out[$last]['end_ms'] = max($out[$last]['end_ms'], $e); // potongan bersambung → satu potongan
            } else {
                $out[] = ['start_ms' => $s, 'end_ms' => $e];
            }
        }

        return $out;
    }

    /** FR-PUB-04: file SRT dari transkrip (dengan edit caption user). */
    public function srt(Clip $clip)
    {
        $this->ensureOwned($clip);
        $clip->load('video.transcript');

        $fmt = fn (int $ms) => sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms % 3600000, 60000), intdiv($ms % 60000, 1000), $ms % 1000);
        $lines = [];
        $words = $clip->words();
        $n = 0;
        // Potong per segmen supaya satu baris SRT tidak menyeberangi sambungan clip gabungan.
        foreach ($clip->segmentList() as $seg) {
            $inSeg = array_values(array_filter($words, fn ($w) => $w['s'] >= $seg['start_ms'] && $w['e'] <= $seg['end_ms']));
            foreach (array_chunk($inSeg, 6) as $chunk) {
                $s = $clip->clipTime($chunk[0]['s']);
                $e = $clip->clipTime(end($chunk)['e']);
                $lines[] = (++$n)."\n".$fmt($s).' --> '.$fmt($e)."\n".implode(' ', array_column($chunk, 'w'))."\n";
            }
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'application/x-subrip; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="clip-'.$clip->rank.'.srt"',
        ]);
    }
}
