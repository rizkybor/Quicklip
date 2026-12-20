<?php

namespace App\Http\Resources;

use App\Models\Clip;
use App\Services\DescriptionTemplates;
use App\Services\Media;
use App\Services\SlopGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin Clip */
class ClipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $guard = app(SlopGuard::class);
        $detail = $request->routeIs('clips.show', 'clips.update', 'clips.translate', 'clips.store', 'clips.merge', 'clips.dub', 'clips.dub.destroy', 'clips.describe', 'clips.cover');

        return [
            'id' => $this->id,
            'source_video_id' => $this->source_video_id,
            'rank' => $this->rank,
            'start_ms' => $this->start_ms,
            'end_ms' => $this->end_ms,
            'duration_ms' => $this->durationMs(),
            'segments' => $this->segmentList(),
            'merged' => $this->isMerged(),
            'viral_score' => $this->viral_score,
            'score_label' => $this->scoreLabel(),
            'manual' => (bool) $this->manual,
            'visible' => $this->manual || $this->viral_score >= Clip::VISIBLE_MIN_SCORE,
            'hook' => $this->hook,
            'reason' => $this->reason,
            'standalone_context' => $this->standalone_context,
            'title' => $this->title,
            'description' => $this->description,
            'summary' => $this->summary,
            'description_auto' => [
                'status' => $this->description_status,
                'source' => $this->description_source,
                'error' => $this->description_error,
            ],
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
            'dub' => [
                'enabled' => (bool) $this->dub_enabled,
                'status' => $this->dub_status,
                'error' => $this->dub_error,
                'name' => $this->dub_name,
                'duration_ms' => $this->dub_duration_ms,
                'offset_ms' => $this->dub_offset_ms,
                'source_volume' => $this->dub_source_volume,
                'language' => $this->dub_language,
                'translated' => ! empty($this->dub_translated_words),
                'url' => Media::url($this->dub_key, 60),
            ],
            'translation_status' => $this->translation_status,
            'translation_error' => $this->translation_error,
            'crop' => (object) $this->crop,
            'output' => $this->outputFormat(),
            'source_credit' => (bool) $this->source_credit,
            'channel_watermark' => (bool) $this->channel_watermark,
            'source' => $this->video?->sourceCredit(),
            'quality' => (object) $this->quality,
            'status' => $this->status,
            'render_status' => $this->render_status,
            'render_progress' => (int) $this->render_progress,
            'edited' => $this->edited,
            'final_ready' => $this->final_key && ! $this->final_stale,
            'preview_url' => Media::url($this->preview_key, 60),
            'thumbnail_url' => Media::url($this->thumbnail_key, 60),
            'cover' => [
                'status' => $this->cover_status,
                'error' => $this->cover_error,
                'settings' => $this->cover_settings,
                'url' => Media::url($this->cover_key, 60),
                'download_url' => Media::url($this->cover_key, 60, Str::limit(Str::slug($this->title ?: $this->hook ?: 'clip', '-', 'id'), 60, '').'-thumbnail.jpg'),
            ],
            'cover_intro_ms' => (int) $this->cover_intro_ms,
            'cover_styles' => $this->when($detail, fn () => collect(Clip::COVER_STYLES)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values()),
            'cover_effects' => $this->when($detail, fn () => collect(Clip::COVER_EFFECTS)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values()),
            'video_filters' => $this->when($detail, fn () => collect(Clip::videoFilters())
                ->map(fn ($label, $id) => ['id' => $id, 'label' => $label, 'style' => isset(Clip::VIDEO_STYLES[$id])])->values()),
            'title_issues' => $this->title ? $guard->checkTitle($this->title) : [],
            'hashtag_issues' => $guard->checkHashtags($this->hashtags ?? []),
            'publications' => $this->whenLoaded('publications', fn () => PublicationResource::collection($this->publications)),
            'words' => $this->when($detail, fn () => $this->words()),
            // Konteks ±20 detik untuk memperluas trim di editor.
            'transcript' => $this->when($detail, fn () => $this->words(20000)),
            'translation' => $this->when($detail, fn () => $this->translatedWords()),
            'translation_stale' => $this->when($detail, fn () => $this->translationStale()),
            'dub_captions' => $this->when($detail, fn () => $this->hasDub() ? $this->dubCaptionWords() : []),
            'dub_original' => $this->when($detail, fn () => $this->dub_translated_words ? implode(' ', array_column($this->dub_words ?? [], 'w')) : null),
            'niche' => $this->when($detail, fn () => $this->video->niche ? [
                'niche' => $this->video->niche['niche'] ?? null,
                'sub_niche' => $this->video->niche['sub_niche'] ?? null,
                'formulas' => $this->video->niche['title_formulas'] ?? [],
                'hashtags' => $this->video->niche['hashtags'] ?? [],
                'source' => $this->video->niche['source'] ?? null,
            ] : null),
            'niche_status' => $this->when($detail, fn () => $this->video->niche_status),
            'title_references' => $this->when($detail, fn () => $this->video->niche['clip_titles'][$this->id] ?? []),
            'output_presets' => $this->when($detail, fn () => config('quicklip.output_presets')),
            'template_vars' => $this->when($detail, fn () => app(DescriptionTemplates::class)->variablesFor($this->resource)),
            'video' => $this->when($detail, fn () => [
                'id' => $this->video->id,
                'title' => $this->video->title,
                'duration_sec' => $this->video->duration_sec,
                'width' => $this->video->width,
                'height' => $this->video->height,
                'proxy_url' => Media::url($this->video->proxy_key, 60),
            ]),
            'updated_at' => $this->updated_at,
        ];
    }
}
