<?php

namespace Tests\Feature;

use App\Http\Controllers\ImportController;
use App\Models\SourceVideo;
use App\Services\Media;
use App\Services\Pipeline;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class YoutubeImportTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL = 'UCabcdefghijklmnopqrstuv';

    private array $dispatched = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        Storage::fake('media');
        $this->dispatched = [];
        $this->app->instance(Pipeline::class, new class($this->dispatched) extends Pipeline
        {
            public function __construct(private array &$log) {}

            public function dispatchImport($video): void
            {
                $this->log[] = ['import', $video->id];
            }

            public function dispatchJob($job): void
            {
                $this->log[] = ['job', $job->id];
            }

            public function dispatchRender($clip, string $quality): void
            {
                $this->log[] = ['render', $clip->id, $quality];
            }

            public function dispatchTranslate($clip): void
            {
                $this->log[] = ['translate', $clip->id];
            }
        });
    }

    private function proWorkspaceWithChannel(): array
    {
        $token = $this->postJson('/api/auth/register', ['name' => 'Sari', 'email' => 'sari@example.com', 'password' => 'rahasia123'])->json('token');
        $auth = ['Authorization' => 'Bearer '.$token];
        $this->postJson('/api/billing/checkout', ['plan' => 'pro'], $auth)->assertOk();
        $this->postJson('/api/channels', ['title' => 'Ngobrol Duit', 'channel_id' => self::CHANNEL], $auth)->assertCreated();

        return $auth;
    }

    private function worker(): array
    {
        return ['X-Worker-Secret' => 'test-secret'];
    }

    public function test_parses_common_youtube_link_shapes(): void
    {
        foreach ([
            'https://www.youtube.com/watch?v=wEiWY341GI0',
            'https://youtube.com/watch?v=wEiWY341GI0&t=42s&list=PL1',
            'https://youtu.be/wEiWY341GI0?si=abc',
            'https://m.youtube.com/watch?v=wEiWY341GI0',
            'https://www.youtube.com/shorts/wEiWY341GI0',
            'https://www.youtube.com/live/wEiWY341GI0?feature=share',
            'youtube.com/watch?v=wEiWY341GI0',
        ] as $url) {
            $this->assertSame('wEiWY341GI0', ImportController::youtubeId($url), $url);
        }
        foreach (['https://vimeo.com/123', 'https://www.youtube.com/@channel', 'https://evil.com/watch?v=wEiWY341GI0', 'bukan link'] as $url) {
            $this->assertNull(ImportController::youtubeId($url), $url);
        }
    }

    public function test_imports_video_from_any_channel_without_connected_channel_or_checkbox(): void
    {
        $token = $this->postJson('/api/auth/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'rahasia123'])->json('token');
        $auth = ['Authorization' => 'Bearer '.$token];

        $id = $this->postJson('/api/imports', ['url' => 'https://youtu.be/wEiWY341GI0'], $auth)
            ->assertStatus(202)->assertJsonPath('data.status', 'importing')->json('data.id');
        $this->assertSame([['import', $id]], $this->dispatched);

        $this->postJson("/api/internal/imports/{$id}/events", [
            'type' => 'meta', 'title' => 'Pertandingan orang lain', 'channel_id' => 'UCeJlXGyEl7kBgQJKADAHM3A',
            'channel_title' => 'FFF', 'duration_sec' => 600,
        ], $this->worker())->assertOk()->assertJsonPath('ok', true);

        $video = SourceVideo::find($id);
        $this->assertSame('importing', $video->status);
        $this->assertNull($video->rights_confirmed_at);
        $this->assertSame('Sumber: FFF · YouTube', $video->sourceCredit()['overlay']);
    }

    public function test_live_streams_are_still_rejected(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $id = $this->postJson('/api/imports', ['url' => 'https://youtu.be/wEiWY341GI0'], $auth)->json('data.id');
        $this->postJson("/api/internal/imports/{$id}/events", [
            'type' => 'meta', 'title' => 'Live', 'channel_id' => 'UCeJlXGyEl7kBgQJKADAHM3A', 'is_live' => true,
        ], $this->worker())->assertOk()->assertJsonPath('ok', false);
        $this->assertSame('failed', SourceVideo::find($id)->status);
        // worker berhenti: event berikutnya ditolak
        $this->postJson("/api/internal/imports/{$id}/events", ['type' => 'imported'], $this->worker())->assertStatus(409);
    }

    public function test_owned_video_imports_and_becomes_processable(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $id = $this->postJson('/api/imports', ['url' => 'https://www.youtube.com/watch?v=wEiWY341GI0', 'rights_confirmed' => true], $auth)->json('data.id');
        $this->postJson('/api/imports', ['url' => 'https://youtu.be/wEiWY341GI0', 'rights_confirmed' => true], $auth)->assertStatus(409);

        $ctx = $this->getJson("/api/internal/imports/{$id}", $this->worker())->assertOk();
        $this->assertSame('https://www.youtube.com/watch?v=wEiWY341GI0', $ctx->json('video.source_url'));

        $this->postJson("/api/internal/imports/{$id}/events", [
            'type' => 'meta', 'title' => 'Ngobrol Duit Eps 41', 'channel_id' => self::CHANNEL, 'duration_sec' => 5,
        ], $this->worker())->assertJsonPath('ok', true);
        $this->postJson("/api/internal/imports/{$id}/events", ['type' => 'progress', 'downloaded' => 100, 'total' => 1000], $this->worker())->assertOk();

        // worker menaruh file hasil unduhan di storage_key
        $video = SourceVideo::find($id);
        $path = Media::path($video->storage_key);
        @mkdir(dirname($path), 0775, true);
        copy(base_path('tests/fixtures/sample.mp4'), $path);

        $this->postJson("/api/internal/imports/{$id}/events", ['type' => 'imported'], $this->worker())->assertJsonPath('ok', true);

        $this->getJson("/api/videos/{$id}", $auth)->assertOk()
            ->assertJsonPath('data.status', 'uploaded')
            ->assertJsonPath('data.origin', 'youtube')
            ->assertJsonPath('data.title', 'Ngobrol Duit Eps 41')
            ->assertJsonPath('data.duration_sec', 5);
    }

    public function test_plan_duration_limit_is_enforced_before_download(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $id = $this->postJson('/api/imports', ['url' => 'https://youtu.be/wEiWY341GI0', 'rights_confirmed' => true], $auth)->json('data.id');

        $this->postJson("/api/internal/imports/{$id}/events", [
            'type' => 'meta', 'title' => 'Siaran panjang', 'channel_id' => self::CHANNEL, 'duration_sec' => 4 * 3600,
        ], $this->worker())->assertJsonPath('ok', false);
        $this->assertSame('failed', SourceVideo::find($id)->status);
    }

    private function importedVideo(array $auth): string
    {
        $id = $this->postJson('/api/imports', ['url' => 'https://youtu.be/wEiWY341GI0', 'rights_confirmed' => true], $auth)->json('data.id');
        $this->postJson("/api/internal/imports/{$id}/events", [
            'type' => 'meta', 'title' => 'Persija vs Persib | Liga 1', 'channel_id' => self::CHANNEL,
            'channel_title' => 'Ngobrol Bola', 'duration_sec' => 5,
        ], $this->worker())->assertJsonPath('ok', true);
        $path = Media::path(SourceVideo::find($id)->storage_key);
        @mkdir(dirname($path), 0775, true);
        copy(base_path('tests/fixtures/sample.mp4'), $path);
        $this->postJson("/api/internal/imports/{$id}/events", ['type' => 'imported'], $this->worker())->assertJsonPath('ok', true);

        return $id;
    }

    public function test_clips_from_youtube_always_credit_the_original_owner(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);

        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '15-30', 'max_clips' => 3, 'content_type' => 'sports'], $auth)
            ->assertStatus(202)->json('data.id');
        $ctx = $this->getJson("/api/internal/jobs/{$job}", $this->worker())->assertOk();
        $this->assertSame('sports', $ctx->json('job.settings.content_type'));
        $this->assertSame('auto', $ctx->json('job.settings.language'));

        $clipId = $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [[
            'start_ms' => 0, 'end_ms' => 5000, 'viral_score' => 80, 'hook' => 'Gol', 'title' => 'Gol — Persija vs Persib',
            'description' => 'Gol menit 3.', 'hashtags' => ['#Shorts', '#sepakbola', '#gol'], 'crop' => ['mode' => 'fit', 'x' => 0.5],
        ]]], $this->worker())->assertOk()->json('clips.0.id');

        $credit = 'Sumber video asli: Ngobrol Bola — https://www.youtube.com/watch?v=wEiWY341GI0';
        $clip = $this->getJson("/api/clips/{$clipId}", $auth)->assertOk()
            ->assertJsonPath('data.source_credit', true)
            ->assertJsonPath('data.source.owner', 'Ngobrol Bola')
            ->assertJsonPath('data.crop.mode', 'fit');
        $this->assertStringContainsString($credit, $clip->json('data.description'));

        // watermark sumber ikut dirender
        $this->assertSame('Sumber: Ngobrol Bola · YouTube', $this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render.source_credit'));

        // menghapus kredit dari deskripsi → otomatis ditambahkan lagi; mematikan watermark → render ulang tanpa overlay
        $res = $this->patchJson("/api/clips/{$clipId}", ['description' => 'Gol cantik.', 'source_credit' => false], $auth)->assertOk();
        $this->assertSame("Gol cantik.\n\n{$credit}", $res->json('data.description'));
        $this->assertFalse($res->json('data.source_credit'));
        $this->assertContains(['render', $clipId, 'preview'], $this->dispatched);
        $this->assertNull($this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render.source_credit'));

        // publish tanpa deskripsi tetap memuat kredit
        $channel = $this->getJson('/api/channels', $auth)->json('data.0.id');
        $this->postJson("/api/clips/{$clipId}/publications", [
            'youtube_channel_id' => $channel, 'title' => 'Gol — Persija vs Persib', 'description' => null,
            'tags' => ['#Shorts', '#sepakbola', '#gol'], 'privacy' => 'public',
        ], $auth)->assertSuccessful()->assertJsonPath('data.description', $credit);
    }

    public function test_captions_can_be_translated_to_indonesian_and_switched_back(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '15-30', 'max_clips' => 3, 'translate_to' => 'id'], $auth)
            ->assertStatus(202)->json('data.id');
        $this->assertSame('id', $this->getJson("/api/internal/jobs/{$job}", $this->worker())->json('job.settings.translate_to'));

        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'transcript', 'language' => 'en', 'words' => [
            ['w' => 'What', 's' => 0, 'e' => 300, 'sp' => 0], ['w' => 'a', 's' => 300, 'e' => 400, 'sp' => 0],
            ['w' => 'save!', 's' => 400, 'e' => 1000, 'sp' => 0],
        ]], $this->worker())->assertOk();
        $clipId = $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [[
            'start_ms' => 0, 'end_ms' => 6000, 'viral_score' => 80, 'hook' => 'Penyelamatan',
            'translated_words' => [['w' => 'Penyelamatan', 's' => 0, 'e' => 600], ['w' => 'hebat!', 's' => 600, 'e' => 1000]],
            'translation_status' => 'done',
        ]]], $this->worker())->assertOk()->json('clips.0.id');

        $clip = $this->getJson("/api/clips/{$clipId}", $auth)->assertOk()
            ->assertJsonPath('data.caption_language', 'id')->assertJsonPath('data.has_translation', true);
        $this->assertSame(['Penyelamatan', 'hebat!'], array_column($clip->json('data.words'), 'w'));
        $this->assertSame(['What', 'a', 'save!'], array_column($clip->json('data.transcript'), 'w'));
        $this->assertSame(['Penyelamatan', 'hebat!'], array_column($this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('words'), 'w'));
        $this->assertStringContainsString('Penyelamatan hebat!', $this->get("/api/clips/{$clipId}/srt", $auth)->getContent());

        // edit kata terjemahan, lalu kembali ke bahasa asli → render ulang preview
        $this->patchJson("/api/clips/{$clipId}", ['caption_overrides' => ['t1' => 'keren!']], $auth)->assertOk()
            ->assertJsonPath('data.words.1.w', 'keren!');
        $this->patchJson("/api/clips/{$clipId}", ['caption_language' => 'source'], $auth)->assertOk()
            ->assertJsonPath('data.words.2.w', 'save!');
        $this->assertContains(['render', $clipId, 'preview'], $this->dispatched);

        // terjemah ulang on-demand: worker mengirim hasil baru, edit lama untuk terjemahan dibuang
        $this->postJson("/api/clips/{$clipId}/translate", [], $auth)->assertOk()->assertJsonPath('data.translation_status', 'pending')
            ->assertJsonStructure(['data' => ['video' => ['proxy_url'], 'words', 'transcript', 'translation']]);
        $this->postJson("/api/clips/{$clipId}/translate", [], $auth)->assertStatus(409);
        $this->assertContains(['translate', $clipId], $this->dispatched);
        $ctx = $this->getJson("/api/internal/clips/{$clipId}", $this->worker());
        $this->assertSame(['What', 'a', 'save!'], array_column($ctx->json('source_words'), 'w'));
        $this->assertSame('en', $ctx->json('language'));
        $this->postJson("/api/internal/clips/{$clipId}/events", ['type' => 'translated', 'words' => [
            ['w' => 'Penyelamatan', 's' => 0, 'e' => 500], ['w' => 'gemilang!', 's' => 500, 'e' => 1000],
        ]], $this->worker())->assertOk();
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.caption_language', 'id')
            ->assertJsonPath('data.translation_status', 'done')->assertJsonPath('data.words.1.w', 'gemilang!');

        // gagal → status failed dengan pesan, caption tetap
        $this->postJson("/api/clips/{$clipId}/translate", [], $auth)->assertOk();
        $this->postJson("/api/internal/clips/{$clipId}/events", ['type' => 'translation_failed', 'error' => 'Kredensial Claude belum ada.'], $this->worker())->assertOk();
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.translation_status', 'failed')
            ->assertJsonPath('data.translation_error', 'Kredensial Claude belum ada.')->assertJsonPath('data.words.1.w', 'gemilang!');
    }

    public function test_background_music_is_optional_with_adjustable_volume(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '15-30', 'max_clips' => 3], $auth)->json('data.id');
        $clipId = $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [[
            'start_ms' => 0, 'end_ms' => 5000, 'viral_score' => 80, 'hook' => 'Gol',
        ]]], $this->worker())->json('clips.0.id');

        // default: tanpa backsound, suara asli 100%
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.music_track_id', null)->assertJsonPath('data.source_volume', 100);
        $this->assertNull($this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render.music'));

        // unggah ke pustaka; file bukan audio ditolak
        $this->post('/api/music', ['file' => UploadedFile::fake()->create('catatan.txt', 1)], $auth + ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post('/api/music', ['file' => UploadedFile::fake()->createWithContent('rusak.mp3', 'bukan audio')], $auth + ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $song = new UploadedFile(base_path('tests/fixtures/song.mp3'), 'Lagu Semangat.mp3', 'audio/mpeg', null, true);
        $track = $this->post('/api/music', ['file' => $song], $auth + ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.name', 'Lagu Semangat')->assertJsonPath('data.duration_sec', 3)->json('data.id');
        $this->getJson('/api/music', $auth)->assertJsonCount(1, 'data');

        // pasang di clip + atur volume → render ulang preview
        $this->patchJson("/api/clips/{$clipId}", ['music_track_id' => $track, 'music_volume' => 40, 'source_volume' => 70, 'music_offset_ms' => 4500], $auth)
            ->assertOk()->assertJsonPath('data.music_volume', 40)->assertJsonPath('data.source_volume', 70);
        $this->assertContains(['render', $clipId, 'preview'], $this->dispatched);
        $render = $this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render');
        $this->assertSame(40, $render['music']['volume']);
        $this->assertSame(1500, $render['music']['offset_ms']); // 4,5 dtk di lagu 3 dtk → berputar ke 1,5 dtk
        $this->assertSame(70, $render['source_volume']);
        $this->assertFileExists(Media::path(\App\Models\MusicTrack::find($track)->storage_key));

        $this->patchJson("/api/clips/{$clipId}", ['music_volume' => 101], $auth)->assertUnprocessable();
        $this->patchJson("/api/clips/{$clipId}", ['music_track_id' => '00000000-0000-0000-0000-000000000000'], $auth)->assertUnprocessable();

        // workspace lain tidak bisa memakai atau menghapus lagu ini
        $this->app['auth']->forgetGuards(); // guard menyimpan user dari request sebelumnya
        $other = ['Authorization' => 'Bearer '.$this->postJson('/api/auth/register', ['name' => 'Lain', 'email' => 'lain@example.com', 'password' => 'rahasia123'])->json('token')];
        $this->app["auth"]->forgetGuards();
        $this->deleteJson("/api/music/{$track}", [], $other)->assertNotFound();
        $this->app["auth"]->forgetGuards();

        // matikan backsound per clip
        $this->patchJson("/api/clips/{$clipId}", ['music_track_id' => null], $auth)->assertOk()->assertJsonPath('data.music_track_id', null);
        $this->patchJson("/api/clips/{$clipId}", ['music_track_id' => $track], $auth)->assertOk();

        // hapus dari pustaka → clip kembali tanpa backsound, file ikut terhapus
        $key = \App\Models\MusicTrack::find($track)->storage_key;
        $this->deleteJson("/api/music/{$track}", [], $auth)->assertNoContent();
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.music_track_id', null);
        $this->assertFileDoesNotExist(Media::path($key));
    }

    public function test_manual_mode_prepares_video_and_creator_picks_clip_range(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);

        // belum disiapkan → belum bisa membuat clip manual
        $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000], $auth)->assertStatus(409);

        // mode manual tidak butuh durasi target / jumlah clip
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual', 'transcribe' => false], $auth)
            ->assertStatus(202)->json('data.id');
        $settings = $this->getJson("/api/internal/jobs/{$job}", $this->worker())->json('job.settings');
        $this->assertSame('manual', $settings['analysis']);
        $this->assertFalse($settings['transcribe']);
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();

        $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 3000], $auth)->assertUnprocessable();
        $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 9000], $auth)->assertUnprocessable(); // > durasi video 5 dtk
        $clip = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000], $auth)->assertCreated()
            ->assertJsonPath('data.manual', true)->assertJsonPath('data.visible', true)
            ->assertJsonPath('data.source_credit', true)->assertJsonStructure(['data' => ['video' => ['proxy_url']]]);
        $clipId = $clip->json('data.id');
        $this->assertStringContainsString('Sumber video asli: Ngobrol Bola', $clip->json('data.description'));
        $this->assertContains(['render', $clipId, 'preview'], $this->dispatched);

        // proses ulang otomatis (tanpa AI) tidak menghapus clip manual
        $job2 = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'local', 'duration' => '15-30', 'max_clips' => 3], $auth)->json('data.id');
        $this->assertSame('local', $this->getJson("/api/internal/jobs/{$job2}", $this->worker())->json('job.settings.analysis'));
        $this->postJson("/api/internal/jobs/{$job2}/events", ['type' => 'clips', 'clips' => [[
            'start_ms' => 0, 'end_ms' => 5000, 'viral_score' => 70, 'hook' => 'Otomatis',
        ]]], $this->worker())->assertOk();
        $list = $this->getJson("/api/videos/{$videoId}/clips", $auth)->assertOk()->json('data');
        $this->assertSame([true, false], array_column($list, 'manual'));
        $this->assertSame($clipId, $list[0]['id']);
    }

    public function test_uploaded_videos_have_no_source_credit(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $video = SourceVideo::create([
            'workspace_id' => $this->getJson('/api/me', $auth)->json('workspace.id'), 'uploaded_by' => $this->getJson('/api/me', $auth)->json('user.id'),
            'origin' => 'upload', 'title' => 'Podcast', 'status' => 'uploaded',
        ]);
        $this->assertNull($video->sourceCredit());
        $this->assertSame('Deskripsi.', $video->withCredit('Deskripsi.'));
    }

    public function test_channel_watermark_follows_workspace_default_and_can_be_turned_off(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $this->patchJson('/api/workspace', ['watermark_text' => '  @NgobrolBola ', 'watermark_default' => true], $auth)
            ->assertOk()->assertJsonPath('data.watermark_text', '@NgobrolBola');
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '15-30', 'max_clips' => 3], $auth)->json('data.id');
        $clipId = $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [[
            'start_ms' => 0, 'end_ms' => 5000, 'viral_score' => 70, 'hook' => 'Halo', 'title' => 'Halo',
        ]]], $this->worker())->json('clips.0.id');

        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.channel_watermark', true);
        $this->patchJson('/api/workspace', ['watermark_style' => ['position' => 'center', 'size' => 7.5, 'opacity' => 35]], $auth)->assertOk()
            ->assertJsonPath('data.watermark_style.position', 'center');
        $this->patchJson('/api/workspace', ['watermark_style' => ['position' => 'middle']], $auth)->assertUnprocessable();
        $style = $this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render.channel_watermark_style');
        $this->assertEquals(['position' => 'center', 'size' => 7.5, 'opacity' => 35], $style);
        $this->assertSame('@NgobrolBola', $this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render.channel_watermark'));

        $this->patchJson("/api/clips/{$clipId}", ['channel_watermark' => false], $auth)->assertJsonPath('data.channel_watermark', false);
        $this->assertNull($this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render.channel_watermark'));
        $this->assertContains(['render', $clipId, 'preview'], $this->dispatched);
    }
}
