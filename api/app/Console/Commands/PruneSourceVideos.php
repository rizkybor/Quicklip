<?php

namespace App\Console\Commands;

use App\Models\SourceVideo;
use App\Services\Media;
use Illuminate\Console\Command;

/** PRD NFR Privasi: video sumber dihapus otomatis 7 hari (Free) / 30 hari (berbayar). Clip tetap disimpan. */
class PruneSourceVideos extends Command
{
    protected $signature = 'quicklip:prune-sources';

    protected $description = 'Hapus file video sumber & proxy yang sudah lewat masa retensi';

    public function handle(): int
    {
        $count = 0;
        SourceVideo::where('expires_at', '<', now())->whereNotNull('storage_key')
            ->where('status', '!=', 'processing')
            ->chunkById(100, function ($videos) use (&$count) {
                foreach ($videos as $video) {
                    foreach ([$video->storage_key, $video->proxy_key, $video->dir().'/audio.wav'] as $key) {
                        if ($key && Media::disk()->exists($key)) {
                            Media::disk()->delete($key);
                        }
                    }
                    $video->update(['storage_key' => null, 'proxy_key' => null, 'status' => 'expired']);
                    $count++;
                }
            });

        // Import YouTube yang macet (worker mati di tengah unduhan) supaya tidak "Mengimpor" selamanya.
        $stuck = SourceVideo::where('status', 'importing')->where('updated_at', '<', now()->subHours(3))
            ->update(['status' => 'failed', 'error' => 'Import terhenti. Coba tempel link-nya lagi.']);

        $this->info("{$count} video sumber dihapus, {$stuck} import macet ditandai gagal.");

        return self::SUCCESS;
    }
}
