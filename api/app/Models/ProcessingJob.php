<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcessingJob extends Model
{
    use HasUuids;

    public const STEPS = ['ingest', 'transcribe', 'analyze', 'refine', 'render_preview'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['settings' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(SourceVideo::class, 'source_video_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(JobStep::class)->orderBy('position');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['succeeded', 'failed'], true);
    }
}
