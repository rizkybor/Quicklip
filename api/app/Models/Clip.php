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

    /** Batas keras durasi setiap clip (YouTube Shorts): 3 menit. */
    public const MAX_MS = 180000;

    public const TEMPLATES = ['bold_pop', 'clean', 'karaoke', 'highlight', 'minimal'];

    /** Bingkai default clip baru: seluruh frame di tengah dengan latar blur (9:16). */
    public const DEFAULT_CROP = ['mode' => 'fit', 'x' => 0.5, 'y' => 0.5, 'zoom' => 1, 'bg' => 'blur'];

    /**
     * Format keluaran yang dipakai render: preset platform atau ukuran custom. Default YouTube Shorts.
     *
     * @return array{preset: string, width: int, height: int, platform: string, name: string}
     */
    public function outputFormat(): array
    {
        $presets = collect(config('quicklip.output_presets'))->keyBy('id');
        $preset = $this->output['preset'] ?? 'youtube_shorts';
        if ($preset === 'custom' && isset($this->output['width'], $this->output['height'])) {
            return ['preset' => 'custom', 'width' => (int) $this->output['width'], 'height' => (int) $this->output['height'],
                'platform' => 'Custom', 'name' => $this->output['width'].'×'.$this->output['height']];
        }
        $p = $presets->get($preset) ?? $presets->get('youtube_shorts');

        return ['preset' => $p['id'], 'width' => $p['width'], 'height' => $p['height'], 'platform' => $p['platform'], 'name' => $p['name']];
    }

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
            'segments' => 'array',
            'dub_enabled' => 'boolean',
            'dub_words' => 'array',
            'dub_translated_words' => 'array',
            'crop' => 'array',
            'output' => 'array',
            'quality' => 'array',
            'standalone_context' => 'boolean',
            'edited' => 'boolean',
            'final_stale' => 'boolean',
            'cover_settings' => 'array',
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
        return array_sum(array_map(fn ($s) => $s['end_ms'] - $s['start_ms'], $this->segmentList()));
    }

    /**
     * Potongan waktu clip di video sumber, berurutan sesuai urutan tayang.
     *
     * @return list<array{start_ms: int, end_ms: int}>
     */
    public function segmentList(): array
    {
        return $this->segments ?: [['start_ms' => $this->start_ms, 'end_ms' => $this->end_ms]];
    }

    /** Gaya thumbnail yang bisa dipilih (id => label). Rendernya di worker/quicklip/cover.py. */
    public const COVER_STYLES = [
        'volt' => 'Sorot',
        'impact' => 'Impact',
        'news' => 'Editorial',
        'duo' => 'Duo',
        'minimal' => 'Elegan',
    ];

    /** Efek/filter warna (id => label): untuk frame thumbnail dan untuk video (crop.filter). */
    public const COVER_EFFECTS = [
        'normal' => 'Normal',
        'vivid' => 'Vivid',
        'cinematic' => 'Sinematik',
        'dramatic' => 'Dramatis',
        'mono' => 'Mono',
        'glow' => 'Glow',
    ];

    /** Gaya gambar khusus video (crop.filter), di luar filter warna: diterapkan ke seluruh durasi clip. */
    public const VIDEO_STYLES = [
        'manga' => 'Manga 90an',
        'anime' => 'Anime',
        'action' => 'Aksi Retro',
        'sketch' => 'Sketsa',
    ];

    /**
     * Semua pilihan crop.filter untuk video: filter warna + gaya gambar.
     *
     * @return array<string, string>
     */
    public static function videoFilters(): array
    {
        return self::COVER_EFFECTS + self::VIDEO_STYLES;
    }

    /** Pilihan lama thumbnail di awal video (ms). 0 = tidak dipasang, 40 = satu frame (30 fps). */
    public const COVER_INTRO_OPTIONS = [0, 40, 500, 1000, 2000];

    /** Thumbnail sudah ada dan rasionya mengikuti clip, jadi bisa dipasang di awal video. */
    public function hasClipShapedCover(): bool
    {
        return $this->cover_key !== null && ($this->cover_settings['format'] ?? 'clip') === 'clip';
    }

    /**
     * Waktu di video sumber untuk posisi $ms di clip (clip gabungan: potongan disambung berurutan).
     */
    public function sourceTimeAt(int $ms): int
    {
        $ms = max(0, $ms);
        $segments = $this->segmentList();
        foreach ($segments as $seg) {
            $len = $seg['end_ms'] - $seg['start_ms'];
            if ($ms < $len) {
                return $seg['start_ms'] + $ms;
            }
            $ms -= $len;
        }
        $last = end($segments);

        return max($last['start_ms'], $last['end_ms'] - 40);
    }

    public function isMerged(): bool
    {
        return count($this->segments ?? []) > 1;
    }

    /** Apakah rentang [s, e] (ms di video sumber) masuk salah satu potongan clip. */
    public function covers(int $s, int $e): bool
    {
        foreach ($this->segmentList() as $seg) {
            if ($s >= $seg['start_ms'] && $e <= $seg['end_ms']) {
                return true;
            }
        }

        return false;
    }

    /** Waktu di video sumber → waktu di clip hasil (potongan disambung berurutan). */
    public function clipTime(int $ms): int
    {
        $offset = 0;
        foreach ($this->segmentList() as $seg) {
            if ($ms >= $seg['start_ms'] && $ms <= $seg['end_ms']) {
                return $offset + $ms - $seg['start_ms'];
            }
            $offset += $seg['end_ms'] - $seg['start_ms'];
        }

        return max(0, $ms - $this->start_ms);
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
        if ($padMs === 0 && $this->showsDub()) {
            return $this->dubCaptionWords();
        }
        if ($padMs === 0 && $this->showsTranslation()) {
            return $this->inPlaybackOrder(array_filter($this->translatedWords(), fn ($w) => $this->covers($w['s'], $w['e'])));
        }

        return $this->sourceWords($padMs);
    }

    /** Sidik teks sumber yang diterjemahkan: kata transkrip (dengan koreksi) beserta waktunya. */
    public function sourceFingerprint(): string
    {
        return sha1(json_encode(array_map(fn ($w) => [$w['w'], $w['s'], $w['e']], $this->sourceWords())));
    }

    /** Terjemahan dibuat dari transkrip/potongan yang sudah berubah sejak itu. Data lama tanpa sidik dianggap tidak usang. */
    public function translationStale(): bool
    {
        return ! empty($this->translated_words) && $this->translated_from !== null
            && $this->translated_from !== $this->sourceFingerprint();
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

    public function hasDub(): bool
    {
        return $this->dub_status === 'done' && $this->dub_key && ! empty($this->dub_words);
    }

    public function showsDub(): bool
    {
        return $this->caption_language === 'dub' && $this->dub_enabled && $this->hasDub();
    }

    /**
     * Caption dari rekaman dubbing (terjemahan Indonesia bila ada), dipetakan ke waktu video sumber
     * supaya editor, render, dan SRT bisa memakainya seperti kata transkrip biasa. Indeks "d{n}".
     */
    public function dubCaptionWords(): array
    {
        $out = [];
        $length = $this->durationMs();
        foreach (($this->dub_translated_words ?: $this->dub_words) ?? [] as $n => $w) {
            $s = $this->dub_offset_ms + $w['s'];
            if ($s >= $length) {
                break;
            }
            [$abs, $segEnd] = $this->sourceTime($s);
            $out[] = [
                'w' => $this->caption_overrides["d{$n}"] ?? $w['w'],
                's' => $abs,
                'e' => min($segEnd, $abs + max(40, $w['e'] - $w['s'])),
                'c' => $w['c'] ?? 1,
                'i' => "d{$n}",
            ];
        }

        return $out;
    }

    /**
     * Waktu di clip hasil → [waktu di video sumber, akhir potongan yang memuatnya].
     *
     * @return array{0: int, 1: int}
     */
    public function sourceTime(int $clipMs): array
    {
        $offset = 0;
        $segments = $this->segmentList();
        foreach ($segments as $seg) {
            $len = $seg['end_ms'] - $seg['start_ms'];
            if ($clipMs < $offset + $len) {
                return [$seg['start_ms'] + $clipMs - $offset, $seg['end_ms']];
            }
            $offset += $len;
        }
        $last = end($segments);

        return [$last['end_ms'], $last['end_ms']];
    }

    public function showsTranslation(): bool
    {
        return $this->caption_language === 'id' && ! empty($this->translated_words);
    }

    /**
     * Kata transkrip asli di dalam rentang clip (+ padding), dengan edit caption user diterapkan.
     * Clip gabungan tidak memakai padding: hanya kata di dalam potongannya.
     */
    public function sourceWords(int $padMs = 0): array
    {
        $words = $this->video->transcript?->words ?? [];
        $merged = $this->isMerged();
        $from = $this->start_ms - $padMs;
        $to = $this->end_ms + $padMs;
        $out = [];
        foreach ($words as $i => $w) {
            if ($merged ? $this->covers($w['s'], $w['e']) : ($w['s'] >= $from && $w['e'] <= $to)) {
                $w['i'] = $i;
                $w['w'] = $this->caption_overrides[(string) $i] ?? $w['w'];
                $out[] = $w;
            }
        }

        return $merged ? $this->inPlaybackOrder($out) : $out;
    }

    /** Urutkan kata sesuai urutan tayang clip gabungan (bisa berbeda dari urutan waktu sumber). */
    private function inPlaybackOrder(array $words): array
    {
        $words = array_values($words);
        usort($words, fn ($a, $b) => $this->clipTime($a['s']) <=> $this->clipTime($b['s']));

        return $words;
    }
}
