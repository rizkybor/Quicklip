<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Workspace extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = ['credit_balance'];

    /** Kunci API AI tidak boleh ikut terserialisasi ke mana pun. */
    protected $hidden = ['ai_settings'];

    protected function casts(): array
    {
        return ['custom_vocabulary' => 'array', 'credit_balance' => 'integer', 'watermark_default' => 'boolean', 'watermark_style' => 'array', 'description_templates' => 'array', 'ai_settings' => 'encrypted:array'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_members')->withPivot('role')->withTimestamps();
    }

    public const WATERMARK_POSITIONS = ['top_left', 'top_right', 'center', 'bottom_left', 'bottom_right'];

    /** Gaya watermark channel dengan nilai default. size = % lebar video, opacity = %. */
    public function watermarkStyle(): array
    {
        return array_merge(['position' => 'top_right', 'size' => 4, 'opacity' => 80], $this->watermark_style ?? []);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(SourceVideo::class);
    }

    public function musicTracks(): HasMany
    {
        return $this->hasMany(MusicTrack::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(YoutubeChannel::class);
    }

    public function brandKit(): HasOne
    {
        return $this->hasOne(BrandKit::class);
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(CreditLedger::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isFree(): bool
    {
        return $this->plan->code === 'free';
    }

    /**
     * Konfigurasi AI untuk worker (berisi kunci API; hanya untuk endpoint internal).
     * Null = pakai kredensial bawaan server.
     *
     * @return array{provider: string, model: string|null, api_key: string, base_url: string|null}|null
     */
    public function aiConfig(): ?array
    {
        $ai = $this->ai_settings;
        if (! $ai || ($ai['provider'] ?? 'server') === 'server' || empty($ai['api_key'])) {
            return null;
        }

        return [
            'provider' => $ai['provider'],
            'model' => $ai['model'] ?? null,
            'api_key' => $ai['api_key'],
            'base_url' => $ai['base_url'] ?? config("quicklip.ai_providers.{$ai['provider']}.base_url"),
        ];
    }

    /**
     * Ringkasan aman untuk ditampilkan (tanpa kunci API).
     *
     * @return array{provider: string, model: string|null, base_url: string|null, has_key: bool, key_hint: string|null, updated_at: string|null}
     */
    public function aiSummary(): array
    {
        $ai = $this->ai_settings ?? [];
        $key = (string) ($ai['api_key'] ?? '');

        return [
            'provider' => $ai['provider'] ?? 'server',
            'model' => $ai['model'] ?? null,
            'base_url' => $ai['base_url'] ?? null,
            'has_key' => $key !== '',
            'key_hint' => $key !== '' ? '••••'.substr($key, -4) : null,
            'updated_at' => $ai['updated_at'] ?? null,
        ];
    }
}
