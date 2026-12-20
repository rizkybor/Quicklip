<?php

namespace App\Http\Resources;

use App\Models\Clip;
use App\Services\Media;
use App\Services\SlopGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Clip */
class ClipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $guard = app(SlopGuard::class);
        $detail = $request->routeIs('clips.show', 'clips.update', 'clips.translate', 'clips.store');

        return [
            'id' => $this->id,
            'source_video_id' => $this->source_video_id,
            'rank' => $this->rank,
            'start_ms' => $this->start_ms,
            'end_ms' => $this->end_ms,
            'duration_ms' => $this->durationMs(),
            'viral_score' => $this->viral_score,
            'score_label' => $this->scoreLabel(),
            'manual' => (bool) $this->manual,
            'visible' => $this->manual || $this->viral_score >= Clip::VISIBLE_MIN_SCORE,
            'hook' => $this->hook,
            'reason' => $this->reason,
            'standalone_context' => $this->standalone_context,
            'title' => $this->title,
            'description' => $this->description,
            'hashtags' => $this->hashtags,
            'title_options' => $this->title_options,
            'caption_template' => $this->caption_template,
            'caption_style' => (object) $this->caption_style,
            'caption_language' => $this->caption_language,
            'music_track_id' => $this->music_track_id,
            'music_volume' => $this->music_volume,
            'source_volume' => $this->source_volume,
            'music_offset_ms' => $this->music_offset_ms,
            'has_translation' => ! empty($this->translated_words),
            'translation_status' => $this->translation_status,
            'translation_error' => $this->translation_error,
            'crop' => (object) $this->crop,
            'source_credit' => (bool) $this->source_credit,
            'channel_watermark' => (bool) $this->channel_watermark,
            'source' => $this->video?->sourceCredit(),
            'quality' => (object) $this->quality,
            'status' => $this->status,
            'render_status' => $this->render_status,
            'edited' => $this->edited,
            'final_ready' => $this->final_key && ! $this->final_stale,
            'preview_url' => Media::url($this->preview_key, 60),
            'thumbnail_url' => Media::url($this->thumbnail_key, 60),
            'title_issues' => $this->title ? $guard->checkTitle($this->title) : [],
            'hashtag_issues' => $guard->checkHashtags($this->hashtags ?? []),
            'publications' => $this->whenLoaded('publications', fn () => PublicationResource::collection($this->publications)),
            'words' => $this->when($detail, fn () => $this->words()),
            // Konteks ±20 detik untuk memperluas trim di editor.
            'transcript' => $this->when($detail, fn () => $this->words(20000)),
            'translation' => $this->when($detail, fn () => $this->translatedWords()),
            'video' => $this->when($detail, fn () => [
                'id' => $this->video->id,
                'title' => $this->video->title,
                'duration_sec' => $this->video->duration_sec,
                'width' => $this->video->width,
                'height' => $this->video->height,
                'proxy_url' => Media::url($this->video->proxy_key, 120),
            ]),
            'updated_at' => $this->updated_at,
        ];
    }
}
