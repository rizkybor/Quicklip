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

    /** Platform asal video hasil impor link → nama yang ditampilkan di kredit. */
    public const PLATFORMS = ['youtube' => 'YouTube', 'vidio' => 'Vidio'];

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
     * Kredit pemilik video asli (untuk video hasil impor link).
     *
     * @return array{owner: string, url: string, overlay: string, line: string}|null
     */
    public function sourceCredit(): ?array
    {
        if (! $this->isImported() || ! $this->source_url) {
            return null;
        }
        $platform = self::PLATFORMS[$this->origin];
        $owner = $this->source_channel_title ?: $platform;

        return [
            'owner' => $owner,
            'url' => $this->source_url,
            'overlay' => $owner === $platform ? "Sumber: {$platform}" : "Sumber: {$owner} · {$platform}",
            'line' => "Sumber video asli: {$owner} — {$this->source_url}",
        ];
    }

    /**
     * Label format untuk daftar video, mis. "MP4 · H.264". Null bila belum diperiksa.
     */
    public function formatLabel(): ?string
    {
        $container = match (true) {
            $this->mime === 'video/mp4' => 'MP4',
            $this->mime === 'video/quicktime' => 'MOV',
            in_array($this->mime, ['video/x-matroska', 'video/matroska'], true) => 'MKV',
            $this->mime === 'video/webm' => 'WebM',
            default => ($ext = pathinfo((string) $this->original_filename, PATHINFO_EXTENSION)) ? strtoupper($ext) : null,
        };
        $codec = match ($this->video_codec) {
            null, '' => null,
            'h264' => 'H.264',
            'hevc' => 'HEVC',
            'vp9' => 'VP9',
            'vp8' => 'VP8',
            'av1' => 'AV1',
            'prores' => 'ProRes',
            'mpeg4' => 'MPEG-4',
            default => strtoupper($this->video_codec),
        };
        $parts = array_filter([$container, $codec]);

        return $parts ? implode(' · ', $parts) : null;
    }

    /** Video berasal dari link platform lain (bukan upload file), jadi wajib mencantumkan kredit. */
    public function isImported(): bool
    {
        return array_key_exists((string) $this->origin, self::PLATFORMS);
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
