<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Publication */
class PublicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'clip_id' => $this->clip_id,
            'channel' => $this->channel?->only(['id', 'title', 'is_mock']),
            'youtube_video_id' => $this->youtube_video_id,
            'youtube_url' => $this->youtube_video_id ? "https://youtube.com/shorts/{$this->youtube_video_id}" : null,
            'title' => $this->title,
            'description' => $this->description,
            'privacy' => $this->privacy,
            'publish_at' => $this->publish_at,
            'status' => $this->status,
            'error' => $this->error,
            'created_at' => $this->created_at,
        ];
    }
}
