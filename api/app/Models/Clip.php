<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Clip extends Model
{
    use HasUuids, SoftDeletes;

    /** FR-QUAL-04: di bawah ambang ini clip masuk tab "Kandidat lain". */
    public const VISIBLE_MIN_SCORE = 40;

    public const TEMPLATES = ['bold_pop', 'clean', 'karaoke', 'highlight', 'minimal'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'source_credit' => 'boolean',
            'channel_watermark' => 'boolean',
            'title_options' => 'array',
            'caption_style' => 'array',
            'caption_overrides' => 'array',
            'translated_words' => 'array',
            'crop' => 'array',
            'quality' => 'array',
            'standalone_context' => 'boolean',
            'edited' => 'boolean',
            'final_stale' => 'boolean',
        ];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(SourceVideo::class, 'source_video_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    public function durationMs(): int
    {
        return $this->end_ms - $this->start_ms;
    }

    public function scoreLabel(): string
    {
        return match (true) {
            $this->viral_score >= 85 => 'Sangat kuat',
            $this->viral_score >= 70 => 'Kuat',
            $this->viral_score >= 40 => 'Cukup',
            default => 'Lemah',
        };
    }

    public function musicTrack()
    {
        return $this->belongsTo(MusicTrack::class);
    }

    /**
     * Kata caption aktif di dalam rentang clip, dengan edit user diterapkan.
     * Tanpa padding dan caption_language "id": kata terjemahan (indeks "t{n}"). Dengan padding
     * (panel transkrip untuk trim) selalu transkrip asli.
     */
    public function words(int $padMs = 0): array
    {
        if ($padMs === 0 && $this->showsTranslation()) {
            return array_values(array_filter($this->translatedWords(),
                fn ($w) => $w['s'] >= $this->start_ms && $w['e'] <= $this->end_ms));
        }

        return $this->sourceWords($padMs);
    }

    /** Semua kata terjemahan (indeks "t{n}") dengan edit user diterapkan. */
    public function translatedWords(): array
    {
        $out = [];
        foreach ($this->translated_words ?? [] as $n => $w) {
            $w['i'] = "t{$n}";
            $w['w'] = $this->caption_overrides["t{$n}"] ?? $w['w'];
            $out[] = $w;
        }

        return $out;
    }

    public function showsTranslation(): bool
    {
        return $this->caption_language === 'id' && ! empty($this->translated_words);
    }

    /** Kata transkrip asli di dalam rentang clip (+ padding), dengan edit caption user diterapkan. */
    public function sourceWords(int $padMs = 0): array
    {
        $words = $this->video->transcript?->words ?? [];
        $from = $this->start_ms - $padMs;
        $to = $this->end_ms + $padMs;
        $out = [];
        foreach ($words as $i => $w) {
            if ($w['s'] >= $from && $w['e'] <= $to) {
                $w['i'] = $i;
                $w['w'] = $this->caption_overrides[(string) $i] ?? $w['w'];
                $out[] = $w;
            }
        }

        return $out;
    }
}
