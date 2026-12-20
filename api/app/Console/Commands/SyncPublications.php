<?php

namespace App\Console\Commands;

use App\Models\Publication;
use Illuminate\Console\Command;

/** Tandai Short terjadwal yang sudah melewati publishAt sebagai tayang (mode mock; asli: cek status via API). */
class SyncPublications extends Command
{
    protected $signature = 'quicklip:sync-publications';

    protected $description = 'Sinkronkan status publikasi terjadwal';

    public function handle(): int
    {
        $n = Publication::where('status', 'scheduled')->whereNotNull('youtube_video_id')
            ->where('publish_at', '<=', now())->update(['status' => 'published']);
        $this->info("{$n} publikasi tayang.");

        return self::SUCCESS;
    }
}
