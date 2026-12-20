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

    protected function casts(): array
    {
        return ['custom_vocabulary' => 'array', 'credit_balance' => 'integer', 'watermark_default' => 'boolean', 'watermark_style' => 'array', 'description_templates' => 'array'];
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
}
