<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Plan */
class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'price_idr' => $this->price_idr,
            'monthly_credits' => $this->monthly_credits,
            'max_video_minutes' => $this->max_video_minutes,
            'max_channels' => $this->max_channels,
            'features' => $this->features,
        ];
    }
}
