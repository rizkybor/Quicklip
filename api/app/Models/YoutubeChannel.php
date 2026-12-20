<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class YoutubeChannel extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['access_token_enc', 'refresh_token_enc'];

    protected function casts(): array
    {
        return [
            // Token OAuth dienkripsi at-rest (PRD NFR Keamanan) memakai APP_KEY.
            'access_token_enc' => 'encrypted',
            'refresh_token_enc' => 'encrypted',
            'token_expires_at' => 'datetime',
            'is_mock' => 'boolean',
        ];
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }
}
