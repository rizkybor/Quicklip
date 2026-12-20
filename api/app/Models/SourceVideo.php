<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class SourceVideo extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'niche' => 'array'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function transcript(): HasOne
    {
        return $this->hasOne(Transcript::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(ProcessingJob::class);
    }

    public function latestJob(): HasOne
    {
        return $this->hasOne(ProcessingJob::class)->latest('created_at');
    }

    public function clips(): HasMany
    {
        return $this->hasMany(Clip::class);
    }

    public function dir(): string
    {
        return "workspaces/{$this->workspace_id}/videos/{$this->id}";
    }

    /**
     * Kredit pemilik video asli (hanya untuk import YouTube).
     *
     * @return array{owner: string, url: string, overlay: string, line: string}|null
     */
    public function sourceCredit(): ?array
    {
        if ($this->origin !== 'youtube' || ! $this->source_url) {
            return null;
        }
        $owner = $this->source_channel_title ?: 'YouTube';

        return [
            'owner' => $owner,
            'url' => $this->source_url,
            'overlay' => "Sumber: {$owner} · YouTube",
            'line' => "Sumber video asli: {$owner} — {$this->source_url}",
        ];
    }

    /** Pastikan deskripsi memuat kredit sumber; tidak menggandakan jika sudah ada. */
    public function withCredit(?string $description): ?string
    {
        $credit = $this->sourceCredit();
        if (! $credit) {
            return $description;
        }
        $description = trim((string) $description);
        if (str_contains($description, $credit['url'])) {
            return $description;
        }

        return ltrim($description."\n\n".$credit['line']);
    }

    /** 1 kredit = 1 menit video sumber (dibulatkan ke atas). */
    public function creditCost(): int
    {
        return max(1, (int) ceil(($this->duration_sec ?? 0) / 60));
    }
}
