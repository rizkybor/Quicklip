<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JobStep extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
