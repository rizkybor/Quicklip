<?php

namespace App\Models;

use App\Services\Media;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MusicTrack extends Model
{
    use HasUuids;

    public const EXTENSIONS = ['mp3', 'm4a', 'aac', 'wav', 'ogg'];

    protected $guarded = [];

    public function clips()
    {
        return $this->hasMany(Clip::class);
    }

    /** @return array{id:string,name:string,duration_sec:int,url:?string} */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'duration_sec' => $this->duration_sec,
            'size_bytes' => $this->size_bytes,
            'url' => Media::url($this->storage_key, 120),
        ];
    }
}
