<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProcessingJob */
class JobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'settings' => $this->settings,
            'credits_reserved' => $this->credits_reserved,
            'error' => $this->error,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
            'steps' => $this->whenLoaded('steps', fn () => $this->steps->map(fn ($s) => [
                'name' => $s->name,
                'status' => $s->status,
                'progress' => $s->progress,
                'attempt' => $s->attempt,
                'meta' => $s->meta,
            ])),
        ];
    }
}
