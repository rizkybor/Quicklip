<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['features' => 'array'];
    }

    public function feature(string $key, mixed $default = false): mixed
    {
        return $this->features[$key] ?? $default;
    }

    public static function code(string $code): self
    {
        return static::where('code', $code)->firstOrFail();
    }
}
