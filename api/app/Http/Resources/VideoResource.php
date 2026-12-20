<?php

namespace App\Http\Resources;

use App\Models\SourceVideo;
use App\Services\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SourceVideo */
class VideoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'origin' => $this->origin,
            'source_url' => $this->source_url,
            'original_filename' => $this->original_filename,
            'status' => $this->status,
            'error' => $this->error,
            'size_bytes' => $this->size_bytes,
            'uploaded_bytes' => $this->uploaded_bytes,
            'duration_sec' => $this->duration_sec,
            'width' => $this->width,
            'height' => $this->height,
            'format' => $this->formatLabel(),
            'credit_cost' => $this->duration_sec ? $this->creditCost() : null,
            'thumbnail_url' => Media::url($this->thumbnail_key),
            'proxy_url' => $this->when($request->routeIs('videos.show'), fn () => Media::url($this->proxy_key, 60)),
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
            'clips_count' => $this->whenCounted('clips'),
            'niche' => $this->niche,
            'niche_status' => $this->niche_status,
            'niche_error' => $this->niche_error,
            'latest_job' => new JobResource($this->whenLoaded('latestJob')),
        ];
    }
}
