<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicationResource;
use App\Jobs\PublishClip;
use App\Models\Clip;
use App\Models\Publication;
use App\Models\YoutubeChannel;
use App\Services\Pipeline;
use App\Services\SlopGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class PublicationController extends Controller
{
    public function index()
    {
        $items = Publication::with(['channel', 'clip:id,title,hook,source_video_id'])
            ->whereHas('clip', fn ($q) => $q->where('workspace_id', $this->workspace()->id))
            ->latest()->limit(100)->get();

        return PublicationResource::collection($items);
    }

    /** FR-PUB-01/02 + FR-HUMAN-01/02: publish selalu lewat aksi manusia, dengan batas harian. */
    public function store(Request $request, Clip $clip, SlopGuard $guard, Pipeline $pipeline)
    {
        $this->ensureOwned($clip);
        $ws = $this->workspace();
        abort_unless($ws->plan->feature('publish'), 403, 'Publish ke YouTube tersedia mulai plan Creator. Di plan Free, download clip-nya.');

        $data = $request->validate([
            'youtube_channel_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'tags' => ['array', 'max:15'],
            'tags.*' => ['string', 'max:40'],
            'privacy' => ['required', 'in:public,unlisted,private'],
            'publish_at' => ['nullable', 'date', 'after:now'],
            'acknowledge_warnings' => ['boolean'],
        ]);

        $channel = YoutubeChannel::where('workspace_id', $ws->id)->findOrFail($data['youtube_channel_id']);
        $publishAt = isset($data['publish_at']) ? Carbon::parse($data['publish_at']) : null;
        abort_if($publishAt && ! $ws->plan->feature('schedule'), 403, 'Jadwal publish tersedia mulai plan Pro.');

        $day = ($publishAt ?? now())->copy()->timezone('Asia/Jakarta');
        $countThatDay = Publication::where('youtube_channel_id', $channel->id)
            ->where('status', '!=', 'failed')
            ->whereBetween('publish_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->count();
        if ($countThatDay >= config('quicklip.publish_daily_limit')) {
            throw ValidationException::withMessages([
                'publish_at' => 'Channel ini sudah punya '.$countThatDay.' Short di tanggal itu. Batas default 5/hari untuk menghindari kesan konten massal (kebijakan inauthentic content YouTube). Pilih tanggal lain.',
            ]);
        }

        $issues = array_merge($guard->checkTitle($data['title']), $guard->checkHashtags($data['tags'] ?? []));
        if ($issues && ! ($data['acknowledge_warnings'] ?? false)) {
            return response()->json([
                'message' => 'Metadata terlihat generik. Perbaiki atau konfirmasi untuk tetap publish.',
                'code' => 'slop_warnings',
                'issues' => $issues,
            ], 422);
        }

        $publication = Publication::create([
            'clip_id' => $clip->id,
            'youtube_channel_id' => $channel->id,
            'title' => $data['title'],
            'description' => $clip->video->withCredit($data['description'] ?? null),
            'tags' => $data['tags'] ?? [],
            'privacy' => $data['privacy'],
            'publish_at' => $publishAt ?? now(),
            'status' => 'scheduled',
        ]);

        if (! $clip->final_key || $clip->final_stale) {
            $clip->update(['render_status' => 'queued']);
            $pipeline->dispatchRender($clip, 'final');
        }

        // Upload ke YouTube dilakukan segera; jadwal tayang diatur lewat status.publishAt.
        PublishClip::dispatch($publication->id)->delay(now()->addSeconds(3));

        return (new PublicationResource($publication->load('channel')))
            ->additional(['nudges' => $clip->edited ? [] : [
                'Clip ini 100% hasil mentah AI. Tambahkan hook text atau rapikan caption supaya lebih orisinal.',
            ]])
            ->response()->setStatusCode(201);
    }

    public function destroy(Publication $publication)
    {
        abort_unless($publication->clip->workspace_id === $this->workspace()->id, 404);
        abort_unless($publication->status === 'scheduled' && $publication->publish_at?->isFuture(), 409, 'Hanya publikasi terjadwal yang belum tayang yang bisa dibatalkan.');
        $publication->update(['status' => 'canceled']);

        return new PublicationResource($publication);
    }
}
