<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Workspace */
class WorkspaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $plan = $this->plan;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $request->attributes->get('workspace_role', $this->pivot?->role),
            'credit_balance' => $this->credit_balance,
            'plan' => new PlanResource($plan),
            'custom_vocabulary' => $this->custom_vocabulary,
            'watermark_text' => $this->watermark_text,
            'watermark_default' => (bool) $this->watermark_default,
            'watermark_style' => $this->watermarkStyle(),
            'max_video_bytes' => config('quicklip.upload.max_bytes'),
            'channels_count' => $this->channels()->count(),
            'subscription' => $this->subscriptions()->where('status', 'active')->latest('period_end')->first()?->only(['status', 'interval', 'period_end', 'gateway']),
        ];
    }
}
