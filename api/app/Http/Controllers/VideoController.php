<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobResource;
use App\Http\Resources\VideoResource;
use App\Models\JobStep;
use App\Models\ProcessingJob;
use App\Models\SourceVideo;
use App\Services\CreditService;
use App\Services\Media;
use App\Services\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VideoController extends Controller
{
    public function index()
    {
        $videos = $this->workspace()->videos()
            ->with(['latestJob.steps'])
            ->withCount(['clips' => fn ($q) => $q->where('viral_score', '>=', 40)])
            ->latest()->paginate(20);

        return VideoResource::collection($videos);
    }

    public function show(SourceVideo $video)
    {
        $this->ensureOwned($video);

        return new VideoResource($video->load('latestJob.steps')->loadCount('clips'));
    }

    /** Cari niche video dan referensi judul per clip (dikerjakan worker). */
    public function niche(Request $request, SourceVideo $video, Pipeline $pipeline)
    {
        $this->ensureOwned($video);
        $data = $request->validate(['mode' => ['required', 'in:ai,local']]);
        abort_unless($video->status === 'ready', 409, 'Video belum selesai diproses.');
        abort_if($video->niche_status === 'pending', 409, 'Analisis niche sedang berjalan.');

        $video->update(['niche_status' => 'pending', 'niche_error' => null]);
        $pipeline->dispatchNiche($video, $data['mode']);

        return new VideoResource($video->load('latestJob.steps')->loadCount('clips'));
    }

    public function update(Request $request, SourceVideo $video)
    {
        $this->ensureOwned($video);
        $video->update($request->validate(['title' => ['required', 'string', 'max:200']]));

        return new VideoResource($video);
    }

    public function destroy(SourceVideo $video)
    {
        $this->ensureOwned($video);
        abort_if($video->status === 'processing', 409, 'Video sedang diproses.');
        abort_if($video->clips()->whereHas('publications')->exists(), 409, 'Video punya clip yang sudah dipublish; histori publish tidak boleh hilang.');

        Media::disk()->deleteDirectory($video->dir());
        $video->clips()->forceDelete();
        $video->forceDelete();

        return response()->noContent();
    }

    /**
     * Proses video: reserve kredit dulu supaya user tidak menunggu job yang pasti gagal.
     * analysis: ai = Claude memilih momen; local = heuristik lokal (audio + kata kunci, tanpa API AI);
     * manual = hanya siapkan video (+ caption Whisper opsional), kreator memilih titik clip sendiri.
     */
    public function process(Request $request, SourceVideo $video, CreditService $credits, Pipeline $pipeline)
    {
        $this->ensureOwned($video);
        abort_unless(in_array($video->status, ['uploaded', 'ready', 'failed'], true) && $video->duration_sec, 409, 'Video belum siap diproses.');

        $ws = $this->workspace();
        $data = $request->validate([
            'analysis' => ['nullable', 'in:ai,local,manual'],
            'transcribe' => ['nullable', 'boolean'],
            'duration' => ['required_unless:analysis,manual', 'in:15-30,30-60,60-90,90-180'],
            'max_clips' => ['required_unless:analysis,manual', 'integer', 'min:1', 'max:20'],
            'prompt' => ['nullable', 'string', 'max:300'],
            'caption_template' => ['nullable', 'in:bold_pop,clean,karaoke,highlight,minimal'],
            // talk = obrolan/podcast (pilih per kalimat); sports = pertandingan sepak bola (puncak momen)
            'content_type' => ['nullable', 'in:talk,sports'],
            // Bahasa ucapan di video; auto = dideteksi Whisper dari 30 detik pertama.
            'language' => ['nullable', 'in:auto,id,en'],
            // Terjemahkan caption ke bahasa ini bila ucapan di video berbahasa lain.
            'translate_to' => ['nullable', 'in:id'],
        ]);
        $data['content_type'] ??= 'talk';
        $data['language'] ??= 'auto';
        $data['analysis'] ??= 'ai';
        $data['transcribe'] = (bool) ($data['transcribe'] ?? true);
        if ($data['analysis'] === 'manual') {
            unset($data['prompt']);
        }
        if (! empty($data['prompt']) && ! $ws->plan->feature('prompt_clipping')) {
            abort(403, 'Prompt-based clipping tersedia mulai plan Pro.');
        }

        $job = DB::transaction(function () use ($video, $ws, $data, $credits) {
            $cost = $video->creditCost();
            $job = ProcessingJob::create([
                'workspace_id' => $ws->id,
                'source_video_id' => $video->id,
                'settings' => $data + ['vocabulary' => $ws->custom_vocabulary, 'free_tier' => $ws->isFree()],
                'credits_reserved' => $cost,
            ]);
            foreach (ProcessingJob::STEPS as $i => $name) {
                JobStep::create(['processing_job_id' => $job->id, 'name' => $name, 'position' => $i]);
            }
            $label = $data['analysis'] === 'manual' ? 'Persiapan clip manual' : 'Analisis';
            $credits->consume($ws, $cost, "{$label} “{$video->title}”", $job);
            $video->update(['status' => 'processing', 'error' => null]);

            return $job;
        });

        $pipeline->dispatchJob($job);

        return (new JobResource($job->load('steps')))->response()->setStatusCode(202);
    }

    public function job(ProcessingJob $job)
    {
        $this->ensureOwned($job);

        return new JobResource($job->load('steps'));
    }
}
