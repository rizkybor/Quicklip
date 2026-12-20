<?php

namespace Tests\Feature;

use App\Http\Controllers\ImportController;
use App\Models\Clip;
use App\Models\MusicTrack;
use App\Models\SourceVideo;
use App\Services\Media;
use App\Services\Pipeline;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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

            public function dispatchDub($clip): void
            {
                $this->log[] = ['dub', $clip->id];
            }

            public function dispatchDescribe($clip, string $template): void
            {
                $this->log[] = ['describe', $clip->id, $template];
            }

            public function dispatchNiche($video, string $mode): void
            {
                $this->log[] = ['niche', $video->id, $mode];
            }

            public function dispatchCover($clip): void
            {
                $this->log[] = ['cover', $clip->id];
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

    public function test_parses_vidio_links_and_rejects_protected_vidio_pages(): void
    {
        $long = 'https://www.vidio.com/watch/9793350-aston-villa-vs-paris-saint-germain-highlight?utm_campaign=x&utm_source=google';
        $this->assertSame(
            ['origin' => 'vidio', 'ref' => '9793350', 'url' => 'https://www.vidio.com/watch/9793350-aston-villa-vs-paris-saint-germain-highlight'],
            ImportController::parseSource($long),
        );
        $this->assertSame('9793350', ImportController::parseSource('m.vidio.com/embed/9793350-gol-cantik')['ref']);
        $this->assertSame('youtube', ImportController::parseSource('https://youtu.be/wEiWY341GI0')['origin']);
        // link embed tanpa slug, juga bila tersalin bersama atribut iframe
        $embed = 'https://www.vidio.com/embed/9793350/?autoplay=true&player_only=true&mute=false" width="560" height="317';
        $this->assertSame('https://www.vidio.com/watch/9793350-video', ImportController::parseSource($embed)['url']);
        $this->assertSame('9793350', ImportController::parseSource('<iframe src="https://www.vidio.com/embed/9793350/"></iframe>')['ref']);
        $this->assertArrayHasKey('error', ImportController::parseSource('https://www.vidio.com/premier/4530/liga-champions'));
        $this->assertArrayHasKey('error', ImportController::parseSource('https://www.vidio.com/live/205-sctv'));
        foreach (['https://vidio.com.evil.com/watch/1-a', 'https://www.vidio.com/categories/sports', 'https://www.vidio.com/watch/abc-x'] as $url) {
            $this->assertNull(ImportController::parseSource($url), $url);
        }
    }

    public function test_vidio_share_short_link_is_expanded_only_to_vidio(): void
    {
        Http::fake([
            'vid.id/6yyp4e' => Http::response('', 302, ['Location' => 'https://www.vidio.com/watch/9793350-gol-indah?utm_source=referral']),
            'vid.id/jahat1' => Http::response('', 302, ['Location' => 'https://evil.example.com/watch/1-a']),
        ]);
        $this->assertSame('https://www.vidio.com/watch/9793350-gol-indah?utm_source=referral', ImportController::expandShortLink('https://vid.id/6yyp4e'));
        $this->assertSame('https://youtu.be/wEiWY341GI0', ImportController::expandShortLink('https://youtu.be/wEiWY341GI0'));

        $auth = $this->proWorkspaceWithChannel();
        $this->postJson('/api/imports', ['url' => 'vid.id/6yyp4e', 'rights_confirmed' => true], $auth)
            ->assertStatus(202)->assertJsonPath('data.origin', 'vidio');
        $this->postJson('/api/imports', ['url' => 'https://vid.id/jahat1', 'rights_confirmed' => true], $auth)
            ->assertStatus(422)->assertJsonPath('message', 'Link pendek ini tidak mengarah ke video Vidio.');
    }

    public function test_vidio_import_requires_rights_confirmation_and_credits_vidio(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $url = 'https://www.vidio.com/watch/9793350-gol-indah?utm_source=google';

        $this->postJson('/api/imports', ['url' => $url], $auth)->assertJsonValidationErrors('rights_confirmed');
        $this->postJson('/api/imports', ['url' => 'https://www.vidio.com/premier/4530/liga'], $auth)
            ->assertStatus(422)->assertJsonPath('message', 'Video ini dilindungi oleh Vidio (Premier) dan tidak bisa diimpor.');
        $this->assertSame([], $this->dispatched);

        $id = $this->postJson('/api/imports', ['url' => $url, 'rights_confirmed' => true], $auth)
            ->assertStatus(202)->assertJsonPath('data.origin', 'vidio')->json('data.id');
        $this->assertSame([['import', $id]], $this->dispatched);
        $this->getJson("/api/internal/imports/{$id}", $this->worker())->assertOk()
            ->assertJsonPath('video.origin', 'vidio')->assertJsonPath('video.source_url', 'https://www.vidio.com/watch/9793350-gol-indah');

        $this->postJson("/api/internal/imports/{$id}/events", [
            'type' => 'meta', 'title' => 'Gol indah', 'channel_title' => 'Klub Lokal FC', 'duration_sec' => 300,
        ], $this->worker())->assertOk()->assertJsonPath('ok', true);

        $video = SourceVideo::find($id);
        $this->assertNotNull($video->rights_confirmed_at);
        $this->assertTrue($video->isImported());
        $this->assertSame('Sumber: Klub Lokal FC · Vidio', $video->sourceCredit()['overlay']);
        $this->assertSame('Sumber video asli: Klub Lokal FC — https://www.vidio.com/watch/9793350-gol-indah', $video->sourceCredit()['line']);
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

        // koreksi transkrip setelah diterjemahkan → terjemahan ditandai usang; koreksi kata terjemahan tidak
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.translation_stale', false);
        $this->patchJson("/api/clips/{$clipId}", ['caption_overrides' => ['t1' => 'luar biasa sekali!']], $auth)->assertOk()
            ->assertJsonPath('data.translation_stale', false)->assertJsonPath('data.words.1.w', 'luar biasa sekali!');
        $this->patchJson("/api/clips/{$clipId}", ['caption_overrides' => ['2' => 'saves!']], $auth)->assertOk()
            ->assertJsonPath('data.translation_stale', true);
        $this->postJson("/api/clips/{$clipId}/translate", [], $auth)->assertOk();
        $this->assertSame('saves!', $this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('source_words.2.w'));
        $this->postJson("/api/internal/clips/{$clipId}/events", ['type' => 'translated', 'words' => [
            ['w' => 'Penyelamatan', 's' => 0, 'e' => 500], ['w' => 'gemilang!', 's' => 500, 'e' => 1000],
        ]], $this->worker())->assertOk();
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.translation_stale', false);

        // gagal → status failed dengan pesan, caption tetap
        $this->postJson("/api/clips/{$clipId}/translate", [], $auth)->assertOk();
        $this->postJson("/api/internal/clips/{$clipId}/events", ['type' => 'translation_failed', 'error' => 'Kredensial Claude belum ada.'], $this->worker())->assertOk();
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.translation_status', 'failed')
            ->assertJsonPath('data.translation_error', 'Kredensial Claude belum ada.')->assertJsonPath('data.words.1.w', 'gemilang!');
    }

    public function test_niche_analysis_gives_title_references_and_template_variables(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '15-30', 'max_clips' => 3, 'content_type' => 'sports'], $auth)
            ->assertStatus(202)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'transcript', 'language' => 'fr', 'words' => [
            ['w' => 'But', 's' => 0, 'e' => 400, 'sp' => 0], ['w' => 'de', 's' => 400, 'e' => 600, 'sp' => 0], ['w' => 'Dembélé', 's' => 600, 'e' => 1200, 'sp' => 0],
        ]], $this->worker())->assertOk();
        $clipId = $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [[
            'start_ms' => 0, 'end_ms' => 6000, 'viral_score' => 80, 'hook' => 'But de Dembélé', 'title' => 'Gol Dembélé',
            'description' => 'Dembélé membuka skor.', 'hashtags' => ['#psg'],
        ]]], $this->worker())->assertOk()->json('clips.0.id');

        // belum selesai diproses → ditolak
        $this->postJson("/api/videos/{$videoId}/niche", ['mode' => 'ai'], $auth)->assertStatus(409);
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();

        $this->postJson("/api/videos/{$videoId}/niche", ['mode' => 'bogus'], $auth)->assertStatus(422);
        $this->postJson("/api/videos/{$videoId}/niche", ['mode' => 'ai'], $auth)->assertOk()->assertJsonPath('data.niche_status', 'pending');
        $this->postJson("/api/videos/{$videoId}/niche", ['mode' => 'ai'], $auth)->assertStatus(409);
        $this->assertContains(['niche', $videoId, 'ai'], $this->dispatched);

        $ctx = $this->getJson("/api/internal/videos/{$videoId}/niche", $this->worker())->assertOk()
            ->assertJsonPath('content_type', 'sports')->assertJsonPath('clips.0.summary', 'Dembélé membuka skor.');
        $this->assertStringContainsString('Dembélé', $ctx->json('transcript_sample'));

        $this->postJson("/api/internal/videos/{$videoId}/niche", [
            'type' => 'niche_done', 'mode' => 'ai',
            'niche' => ['niche' => 'Sepak bola', 'sub_niche' => 'Coupe de France · PSG', 'keywords' => ['PSG', 'Dembélé'],
                'hashtags' => ['#psg'], 'title_formulas' => [['pattern' => 'Gol [pemain] | [kompetisi]', 'example' => 'Gol Dembélé | Coupe de France']]],
            'clip_titles' => [$clipId => [['style' => 'seo', 'title' => 'Gol Dembélé bawa PSG unggul']], 'bukan-clip-ini' => [['style' => 'x', 'title' => 'y']]],
        ], $this->worker())->assertOk();

        $video = $this->getJson("/api/videos/{$videoId}", $auth)->assertJsonPath('data.niche_status', 'done')->assertJsonPath('data.niche.niche', 'Sepak bola');
        $this->assertSame([$clipId], array_keys($video->json('data.niche.clip_titles')));
        $clip = $this->getJson("/api/clips/{$clipId}", $auth)->assertOk()
            ->assertJsonPath('data.title_references.0.title', 'Gol Dembélé bawa PSG unggul')
            ->assertJsonPath('data.niche.niche', 'Sepak bola')
            ->assertJsonPath('data.template_vars.ringkasan', 'Dembélé membuka skor.')
            ->assertJsonPath('data.template_vars.kata_kunci', 'PSG, Dembélé')
            ->assertJsonPath('data.template_vars.hashtag', '#psg #Shorts')
            ->assertJsonPath('data.template_vars.channel', 'Ngobrol Duit');
        $this->assertStringContainsString('Sumber video asli: Ngobrol Bola', $clip->json('data.template_vars.sumber'));

        $this->postJson("/api/internal/videos/{$videoId}/niche", ['type' => 'niche_failed', 'error' => 'Kredensial Claude belum ada.'], $this->worker())->assertOk();
        $this->getJson("/api/videos/{$videoId}", $auth)->assertJsonPath('data.niche_status', 'failed')
            ->assertJsonPath('data.niche_error', 'Kredensial Claude belum ada.')->assertJsonPath('data.niche.niche', 'Sepak bola');
    }

    public function test_clips_from_one_video_can_be_merged_into_one_clip(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '15-30', 'max_clips' => 3], $auth)->assertStatus(202)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'transcript', 'language' => 'id', 'words' => [
            ['w' => 'satu', 's' => 1000, 'e' => 1500, 'sp' => 0], ['w' => 'dua', 's' => 20500, 'e' => 21000, 'sp' => 0],
            ['w' => 'tiga', 's' => 40500, 'e' => 41000, 'sp' => 0],
        ]], $this->worker())->assertOk();
        $ids = collect($this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [
            ['start_ms' => 0, 'end_ms' => 6000, 'viral_score' => 90, 'hook' => 'A', 'description' => 'Ringkas A.', 'hashtags' => ['#a']],
            ['start_ms' => 20000, 'end_ms' => 28000, 'viral_score' => 70, 'hook' => 'B', 'description' => 'Ringkas B.', 'hashtags' => ['#b']],
            ['start_ms' => 40000, 'end_ms' => 46000, 'viral_score' => 60, 'hook' => 'C', 'hashtags' => ['#a']],
        ]], $this->worker())->assertOk()->json('clips'))->pluck('id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => 'proxy.mp4'], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();

        SourceVideo::whereKey($videoId)->update(['duration_sec' => 3600]);
        $this->postJson("/api/videos/{$videoId}/clips/merge", ['clip_ids' => [$ids[0]]], $auth)->assertStatus(422);
        $this->postJson("/api/videos/{$videoId}/clips/merge", ['clip_ids' => [$ids[0], $ids[0]]], $auth)->assertStatus(422);

        // urutan mengikuti pilihan kreator, bukan urutan waktu
        $merged = $this->postJson("/api/videos/{$videoId}/clips/merge", ['clip_ids' => [$ids[2], $ids[0]], 'title' => 'Dua momen'], $auth)
            ->assertCreated()->assertJsonPath('data.merged', true)->assertJsonPath('data.duration_ms', 12000)
            ->assertJsonPath('data.segments', [['start_ms' => 40000, 'end_ms' => 46000], ['start_ms' => 0, 'end_ms' => 6000]])
            ->assertJsonPath('data.hashtags', ['#a'])->assertJsonPath('data.manual', true)->assertJsonPath('data.title', 'Dua momen');
        $mergedId = $merged->json('data.id');
        $this->assertSame(['tiga', 'satu'], array_column($merged->json('data.words'), 'w'));
        $this->assertContains(['render', $mergedId, 'preview'], $this->dispatched);
        $this->assertCount(4, $this->getJson("/api/videos/{$videoId}/clips", $auth)->json('data')); // clip asal tetap ada

        // worker menerima potongan; SRT memakai waktu clip gabungan
        $this->assertCount(2, $this->getJson("/api/internal/clips/{$mergedId}", $this->worker())->json('clip.segments'));
        $srt = $this->get("/api/clips/{$mergedId}/srt", $auth)->getContent();
        $this->assertStringContainsString("00:00:00,500 --> 00:00:01,000\ntiga", $srt);
        $this->assertStringContainsString("00:00:07,000 --> 00:00:07,500\nsatu", $srt);

        // potongan bisa diurutkan ulang / dihapus; trim biasa ditolak
        $this->patchJson("/api/clips/{$mergedId}", ['start_ms' => 0], $auth)->assertStatus(422);
        $this->patchJson("/api/clips/{$mergedId}", ['segments' => [['start_ms' => 0, 'end_ms' => 6000], ['start_ms' => 20000, 'end_ms' => 28000]]], $auth)
            ->assertOk()->assertJsonPath('data.duration_ms', 14000)->assertJsonPath('data.start_ms', 0);
        $this->patchJson("/api/clips/{$mergedId}", ['segments' => [['start_ms' => 0, 'end_ms' => 500], ['start_ms' => 20000, 'end_ms' => 28000]]], $auth)
            ->assertStatus(422);

        // clip video lain tidak bisa ikut digabung; total > 3 menit ditolak
        $this->postJson("/api/videos/{$videoId}/clips/merge", ['clip_ids' => [$ids[0], '00000000-0000-4000-8000-000000000000']], $auth)->assertStatus(422);
        $long = Clip::find($ids[1]);
        $long->update(['end_ms' => 200000]);
        $this->postJson("/api/videos/{$videoId}/clips/merge", ['clip_ids' => [$ids[0], $ids[1]]], $auth)->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Maksimal 3 menit'));
    }

    public function test_every_clip_is_capped_at_three_minutes(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $this->postJson("/api/videos/{$videoId}/process", ['duration' => '180-300', 'max_clips' => 3], $auth)->assertStatus(422);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '90-180', 'max_clips' => 3], $auth)->assertStatus(202)->json('data.id');

        // clip dari worker yang kepanjangan dipotong ke 3 menit
        $clip = $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [
            ['start_ms' => 0, 'end_ms' => 240000, 'viral_score' => 80, 'hook' => 'Panjang'],
        ]], $this->worker())->assertOk()->json('clips.0');
        $this->assertSame(180000, $clip['end_ms']);

        SourceVideo::whereKey($videoId)->update(['duration_sec' => 3600]);
        $this->patchJson("/api/clips/{$clip['id']}", ['end_ms' => 181000], $auth)->assertStatus(422);
        $this->patchJson("/api/clips/{$clip['id']}", ['end_ms' => 170000], $auth)->assertOk()->assertJsonPath('data.duration_ms', 170000);
    }

    public function test_uploaded_dub_becomes_audio_and_translated_captions(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['duration' => '15-30', 'max_clips' => 3], $auth)->assertStatus(202)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'transcript', 'language' => 'fr', 'words' => [
            ['w' => 'But', 's' => 1000, 'e' => 1500, 'sp' => 0],
        ]], $this->worker())->assertOk();
        $clipId = $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [
            ['start_ms' => 1000, 'end_ms' => 9000, 'viral_score' => 80, 'hook' => 'But'],
        ]], $this->worker())->assertOk()->json('clips.0.id');

        $this->postJson("/api/clips/{$clipId}/dub", ['file' => UploadedFile::fake()->create('dub.mp3', 10, 'audio/mpeg')], $auth)->assertStatus(422);
        $this->patchJson("/api/clips/{$clipId}", ['caption_language' => 'dub'], $auth)->assertStatus(409);

        $song = new UploadedFile(base_path('tests/fixtures/song.mp3'), 'rekaman saya.mp3', 'audio/mpeg', null, true);
        $this->post("/api/clips/{$clipId}/dub", ['file' => $song, 'language' => 'auto'], $auth + ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.dub.status', 'processing')->assertJsonPath('data.dub.name', 'rekaman saya.mp3')
            ->assertJsonPath('data.dub.enabled', false);
        $this->assertContains(['dub', $clipId], $this->dispatched);
        $this->post("/api/clips/{$clipId}/dub", ['file' => $song], $auth + ['Accept' => 'application/json'])->assertStatus(409);
        $this->assertNotNull($this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('dub_job.key'));

        // worker: rekaman berbahasa Inggris → transkrip + terjemahan Indonesia
        $this->postJson("/api/internal/clips/{$clipId}/events", [
            'type' => 'dub_transcribed', 'language' => 'en',
            'words' => [['w' => 'What', 's' => 0, 'e' => 300, 'c' => 0.9], ['w' => 'a', 's' => 300, 'e' => 400], ['w' => 'goal!', 's' => 400, 'e' => 900]],
            'translated_words' => [['w' => 'Gol', 's' => 0, 'e' => 450], ['w' => 'indah!', 's' => 450, 'e' => 900]],
        ], $this->worker())->assertOk();

        $clip = $this->getJson("/api/clips/{$clipId}", $auth)->assertOk()
            ->assertJsonPath('data.dub.status', 'done')->assertJsonPath('data.dub.enabled', true)->assertJsonPath('data.dub.translated', true)
            ->assertJsonPath('data.caption_language', 'dub')->assertJsonPath('data.dub_original', 'What a goal!');
        $this->assertSame([['Gol', 1000], ['indah!', 1450]], array_map(fn ($w) => [$w['w'], $w['s']], $clip->json('data.words')));
        $this->assertContains(['render', $clipId, 'preview'], $this->dispatched);
        $this->assertStringContainsString("00:00:00,000 --> 00:00:00,900\nGol indah!", $this->get("/api/clips/{$clipId}/srt", $auth)->getContent());

        // geser dubbing 2 dtk → caption ikut bergeser; worker merender dengan dubbing
        $this->patchJson("/api/clips/{$clipId}", ['dub_offset_ms' => 2000, 'dub_source_volume' => 10], $auth)->assertOk()
            ->assertJsonPath('data.words.0.s', 3000);
        $ctx = $this->getJson("/api/internal/clips/{$clipId}", $this->worker());
        $this->assertSame(['key' => $ctx->json('render.dub.key'), 'offset_ms' => 2000, 'source_volume' => 10], $ctx->json('render.dub'));

        // koreksi kata caption dubbing
        $this->patchJson("/api/clips/{$clipId}", ['caption_overrides' => ['d1' => 'cantik!']], $auth)->assertOk()->assertJsonPath('data.words.1.w', 'cantik!');

        // matikan dubbing → suara & caption asli
        $this->patchJson("/api/clips/{$clipId}", ['dub_enabled' => false], $auth)->assertOk()
            ->assertJsonPath('data.caption_language', 'source')->assertJsonPath('data.words.0.w', 'But');
        $this->assertNull($this->getJson("/api/internal/clips/{$clipId}", $this->worker())->json('render.dub'));

        $this->deleteJson("/api/clips/{$clipId}/dub", [], $auth)->assertOk()->assertJsonPath('data.dub.status', null)->assertJsonPath('data.dub.url', null);
        $this->postJson("/api/internal/clips/{$clipId}/events", ['type' => 'dub_failed', 'error' => 'Tidak ada ucapan.'], $this->worker())->assertOk();
        $this->getJson("/api/clips/{$clipId}", $auth)->assertJsonPath('data.dub.error', 'Tidak ada ucapan.');
    }

    public function test_workspace_can_save_its_own_description_templates(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $list = $this->getJson('/api/description-templates', $auth)->assertOk();
        $this->assertContains('seo', array_column($list->json('data.builtin'), 'id'));
        $this->assertSame([], $list->json('data.custom'));
        $this->assertArrayHasKey('ringkasan', $list->json('data.variables'));

        $this->putJson('/api/description-templates', ['templates' => [['name' => '', 'body' => 'x']]], $auth)->assertStatus(422);
        $this->putJson('/api/description-templates', ['templates' => array_fill(0, 11, ['name' => 'a', 'body' => 'b'])], $auth)->assertStatus(422);
        $saved = $this->putJson('/api/description-templates', ['templates' => [['name' => 'Gaya channel', 'body' => "{judul}\n\n{hashtag}"]]], $auth)
            ->assertOk()->assertJsonPath('data.custom.0.name', 'Gaya channel');
        $this->assertStringStartsWith('c_', $saved->json('data.custom.0.id'));

        // workspace lain tidak melihatnya
        $this->app['auth']->forgetGuards();
        $other = $this->postJson('/api/auth/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'rahasia123'])->json('token');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/description-templates', ['Authorization' => 'Bearer '.$other])->assertOk()->assertJsonPath('data.custom', []);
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
        $this->assertFileExists(Media::path(MusicTrack::find($track)->storage_key));

        $this->patchJson("/api/clips/{$clipId}", ['music_volume' => 101], $auth)->assertUnprocessable();
        $this->patchJson("/api/clips/{$clipId}", ['music_track_id' => '00000000-0000-0000-0000-000000000000'], $auth)->assertUnprocessable();

        // workspace lain tidak bisa memakai atau menghapus lagu ini
        $this->app['auth']->forgetGuards(); // guard menyimpan user dari request sebelumnya
        $other = ['Authorization' => 'Bearer '.$this->postJson('/api/auth/register', ['name' => 'Lain', 'email' => 'lain@example.com', 'password' => 'rahasia123'])->json('token')];
        $this->app['auth']->forgetGuards();
        $this->deleteJson("/api/music/{$track}", [], $other)->assertNotFound();
        $this->app['auth']->forgetGuards();

        // matikan backsound per clip
        $this->patchJson("/api/clips/{$clipId}", ['music_track_id' => null], $auth)->assertOk()->assertJsonPath('data.music_track_id', null);
        $this->patchJson("/api/clips/{$clipId}", ['music_track_id' => $track], $auth)->assertOk();

        // hapus dari pustaka → clip kembali tanpa backsound, file ikut terhapus
        $key = MusicTrack::find($track)->storage_key;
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
        // video tanpa ucapan (mis. laga tanpa komentator) → transkrip kosong tetap diterima
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'transcript', 'language' => 'en', 'words' => []], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'transcript', 'language' => 'en'], $this->worker())->assertUnprocessable();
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

    public function test_description_is_filled_from_template_then_rewritten_by_ai_when_connected(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual'], $auth)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();

        // clip manual langsung punya deskripsi dari template pertama, lalu AI diminta menulis ulang
        $clip = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000, 'title' => 'Gol salto di menit akhir'], $auth)
            ->assertCreated()->assertJsonPath('data.description_auto.status', 'processing')
            ->assertJsonPath('data.description_auto.source', 'template');
        $id = $clip->json('data.id');
        $this->assertStringStartsWith("Gol salto di menit akhir\n\n#Shorts", $clip->json('data.description'));
        $this->assertSame(1, substr_count($clip->json('data.description'), 'Sumber video asli: Ngobrol Bola'));
        $this->assertContains(['describe', $id, "{judul}\n\n{ringkasan}\n\n{hashtag}"], $this->dispatched);
        $this->assertSame('Gol salto di menit akhir', $this->getJson("/api/internal/clips/{$id}", $this->worker())->json('describe.vars.judul'));

        $this->postJson("/api/internal/clips/{$id}/events", [
            'type' => 'described', 'description' => "Gol salto di menit akhir\n\nSundulan balik yang menutup laga.\n\n#Shorts #golsalto",
            'summary' => 'Sundulan balik yang menutup laga.', 'hashtags' => ['#GolSalto', 'Ligue 1'],
        ], $this->worker())->assertOk();
        $c = $this->getJson("/api/clips/{$id}", $auth)->assertJsonPath('data.description_auto.status', 'done')
            ->assertJsonPath('data.description_auto.source', 'ai')->assertJsonPath('data.summary', 'Sundulan balik yang menutup laga.');
        $this->assertStringContainsString('Sundulan balik', $c->json('data.description'));
        $this->assertStringContainsString('Sumber video asli: Ngobrol Bola', $c->json('data.description'));
        $this->assertSame(['#Shorts', '#GolSalto', '#Ligue1'], $c->json('data.hashtags'));

        // Claude tidak tersambung → deskripsi template tetap dipakai, alasannya dicatat
        $this->postJson("/api/clips/{$id}/describe", ['template_id' => 'tidak-ada'], $auth)->assertUnprocessable();
        $this->postJson("/api/clips/{$id}/describe", ['template_id' => 'seo'], $auth)->assertOk()->assertJsonPath('data.description_auto.status', 'processing');
        $this->postJson("/api/clips/{$id}/describe", [], $auth)->assertStatus(409);
        $this->postJson("/api/internal/clips/{$id}/events", ['type' => 'describe_failed', 'error' => 'Memakai template: Kredensial Claude belum ada.'], $this->worker())->assertOk();
        $this->getJson("/api/clips/{$id}", $auth)->assertJsonPath('data.description_auto.status', 'done')
            ->assertJsonPath('data.description_auto.source', 'template')
            ->assertJsonPath('data.description_auto.error', 'Memakai template: Kredensial Claude belum ada.');

        // kreator menulis sendiri selama AI bekerja → hasil AI tidak menimpa
        $this->postJson("/api/clips/{$id}/describe", [], $auth)->assertOk();
        $this->patchJson("/api/clips/{$id}", ['description' => 'Tulisan saya sendiri'], $auth)->assertOk()
            ->assertJsonPath('data.description_auto.source', 'manual');
        $this->postJson("/api/internal/clips/{$id}/events", ['type' => 'described', 'description' => 'Versi AI'], $this->worker())
            ->assertOk()->assertJsonPath('ignored', true);
        $this->assertStringStartsWith('Tulisan saya sendiri', $this->getJson("/api/clips/{$id}", $auth)->json('data.description'));
    }

    public function test_video_color_filter_is_saved_with_the_view_and_rerenders(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual'], $auth)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();
        $id = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000], $auth)->assertCreated()->json('data.id');

        $this->patchJson("/api/clips/{$id}", ['crop' => ['filter' => 'sepia']], $auth)->assertUnprocessable();
        Clip::find($id)->update(['render_status' => 'done']); // preview awal sudah selesai
        $this->dispatched = [];
        $this->patchJson("/api/clips/{$id}", ['crop' => ['filter' => 'cinematic']], $auth)->assertOk()
            ->assertJsonPath('data.crop.filter', 'cinematic')->assertJsonPath('data.crop.mode', 'fit');
        $this->assertContains(['render', $id, 'preview'], $this->dispatched);
        $this->assertSame('cinematic', $this->getJson("/api/internal/clips/{$id}", $this->worker())->json('clip.crop.filter'));
    }

    public function test_drawing_styles_apply_to_the_whole_video_but_not_thumbnails(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual'], $auth)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();
        $id = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000], $auth)->assertCreated()->json('data.id');

        $this->getJson("/api/clips/{$id}", $auth)->assertJsonCount(10, 'data.video_filters')
            ->assertJsonPath('data.video_filters.6', ['id' => 'manga', 'label' => 'Manga 90an', 'style' => true])
            ->assertJsonPath('data.video_filters.0.style', false);

        Clip::find($id)->update(['render_status' => 'done']);
        $this->dispatched = [];
        $this->patchJson("/api/clips/{$id}", ['crop' => ['filter' => 'action']], $auth)->assertOk()
            ->assertJsonPath('data.crop.filter', 'action');
        $this->patchJson("/api/clips/{$id}", ['crop' => ['filter' => 'anime']], $auth)->assertOk()
            ->assertJsonPath('data.crop.filter', 'anime');
        $this->patchJson("/api/clips/{$id}", ['crop' => ['filter' => 'sketch']], $auth)->assertOk()
            ->assertJsonPath('data.crop.filter', 'sketch');
        $this->assertContains(['render', $id, 'preview'], $this->dispatched);
        $this->assertSame('sketch', $this->getJson("/api/internal/clips/{$id}", $this->worker())->json('clip.crop.filter'));

        // Gaya gambar hanya untuk video; efek thumbnail tetap daftar efek foto.
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 1000, 'text' => 'Uji', 'style' => 'volt', 'effect' => 'manga'], $auth)
            ->assertUnprocessable()->assertJsonValidationErrors('effect');
    }

    public function test_render_progress_is_reported_while_rendering(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual'], $auth)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();
        $id = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000], $auth)->assertCreated()->json('data.id');
        $event = fn (array $d) => $this->postJson("/api/internal/clips/{$id}/events", $d + ['quality' => 'final'], $this->worker());

        $event(['type' => 'rendering'])->assertOk();
        $event(['type' => 'progress', 'progress' => 140])->assertUnprocessable();
        $event(['type' => 'progress', 'progress' => 42])->assertOk();
        $this->getJson("/api/clips/{$id}", $auth)->assertJsonPath('data.render_status', 'rendering')->assertJsonPath('data.render_progress', 42);

        $event(['type' => 'rendered', 'key' => 'x/final.mp4'])->assertOk();
        $event(['type' => 'progress', 'progress' => 60])->assertOk(); // terlambat: diabaikan
        $this->getJson("/api/clips/{$id}", $auth)->assertJsonPath('data.render_status', 'done')->assertJsonPath('data.render_progress', 100);
    }

    public function test_thumbnail_is_generated_from_a_frame_with_chosen_style(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual'], $auth)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();
        SourceVideo::find($videoId)->update(['duration_sec' => 120]);
        $a = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 10000, 'end_ms' => 16000], $auth)->assertCreated()->json('data.id');
        $b = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 40000, 'end_ms' => 48000], $auth)->json('data.id');
        $id = $this->postJson("/api/videos/{$videoId}/clips/merge", ['clip_ids' => [$a, $b], 'title' => 'Dua momen'], $auth)->json('data.id');

        $this->getJson("/api/clips/{$id}", $auth)->assertJsonCount(5, 'data.cover_styles')->assertJsonPath('data.cover.status', null);
        $this->getJson("/api/clips/{$id}", $auth)->assertJsonCount(6, 'data.cover_effects');
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 1000, 'style' => 'glitter', 'position' => 'top', 'format' => 'clip'], $auth)->assertUnprocessable();
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 1000, 'style' => 'volt', 'effect' => 'sepia', 'position' => 'top', 'format' => 'clip'], $auth)->assertUnprocessable();

        // detik ke-8 clip gabungan = detik ke-2 potongan kedua (40 dtk) di video sumber
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 8000, 'text' => "  Gol   telat\n bikin heboh ", 'style' => 'duo', 'effect' => 'cinematic', 'position' => 'top', 'format' => 'landscape'], $auth)
            ->assertOk()->assertJsonPath('data.cover.status', 'processing')->assertJsonPath('data.cover.settings.text', 'Gol telat bikin heboh');
        $this->assertContains(['cover', $id], $this->dispatched);
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 0, 'style' => 'volt', 'position' => 'top', 'format' => 'clip'], $auth)->assertStatus(409);
        $ctx = $this->getJson("/api/internal/clips/{$id}", $this->worker())->json('cover');
        $this->assertSame(42000, $ctx['source_ms']);
        $this->assertSame(['duo', 'cinematic', 'landscape'], [$ctx['style'], $ctx['effect'], $ctx['format']]);

        $key = 'workspaces/x/clips/'.$id.'/cover-1.jpg';
        Storage::disk('media')->put($key, 'jpg');
        $this->postJson("/api/internal/clips/{$id}/events", ['type' => 'cover_done', 'key' => $key], $this->worker())->assertOk();
        $c = $this->getJson("/api/clips/{$id}", $auth)->assertJsonPath('data.cover.status', 'done');
        $this->assertNotNull($c->json('data.cover.url'));
        $this->assertStringContainsString('dua-momen-thumbnail.jpg', urldecode($c->json('data.cover.download_url')));

        // thumbnail 16:9 tidak bisa dipasang di awal video clip 9:16
        $this->patchJson("/api/clips/{$id}", ['cover_intro_ms' => 1000], $auth)->assertUnprocessable();
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 0, 'text' => 'Gol', 'style' => 'volt', 'position' => 'top', 'format' => 'clip'], $auth)->assertOk();
        $this->postJson("/api/internal/clips/{$id}/events", ['type' => 'cover_done', 'key' => $key], $this->worker())->assertOk();
        $this->patchJson("/api/clips/{$id}", ['cover_intro_ms' => 300], $auth)->assertUnprocessable();
        Clip::find($id)->update(['render_status' => 'done']);
        $this->dispatched = [];
        $this->patchJson("/api/clips/{$id}", ['cover_intro_ms' => 1000], $auth)->assertOk()->assertJsonPath('data.cover_intro_ms', 1000);
        $this->assertContains(['render', $id, 'preview'], $this->dispatched);
        $this->assertSame(['key' => $key, 'ms' => 1000], $this->getJson("/api/internal/clips/{$id}", $this->worker())->json('render.cover_intro'));

        // thumbnail dibuat ulang → video dirender ulang dengan thumbnail baru; ganti ke 16:9 → dilepas dari video
        Clip::find($id)->update(['render_status' => 'done']);
        $this->dispatched = [];
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 0, 'style' => 'impact', 'position' => 'top', 'format' => 'landscape'], $auth)->assertOk();
        $this->postJson("/api/internal/clips/{$id}/events", ['type' => 'cover_done', 'key' => $key], $this->worker())->assertOk();
        $this->assertContains(['render', $id, 'preview'], $this->dispatched);
        $this->getJson("/api/clips/{$id}", $auth)->assertJsonPath('data.cover_intro_ms', 0);
        $this->assertNull($this->getJson("/api/internal/clips/{$id}", $this->worker())->json('render.cover_intro'));

        // batalkan: 0 = tidak dipasang
        $this->patchJson("/api/clips/{$id}", ['cover_intro_ms' => 0], $auth)->assertOk()->assertJsonPath('data.cover_intro_ms', 0);

        // waktu melewati akhir clip dijepit ke frame terakhir; kegagalan worker dilaporkan
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 999999, 'style' => 'minimal', 'position' => 'bottom', 'format' => 'clip'], $auth)
            ->assertOk()->assertJsonPath('data.cover.settings.at_ms', 13960)->assertJsonPath('data.cover.settings.effect', 'normal');
        $this->postJson("/api/clips/{$id}/cover", ['at_ms' => 0, 'style' => 'volt', 'position' => 'top', 'format' => 'poster'], $auth)->assertStatus(422);
        $this->postJson("/api/internal/clips/{$id}/events", ['type' => 'cover_failed', 'error' => 'Frame pada waktu itu tidak bisa diambil.'], $this->worker())->assertOk();
        $this->getJson("/api/clips/{$id}", $auth)->assertJsonPath('data.cover.status', 'failed')
            ->assertJsonPath('data.cover.error', 'Frame pada waktu itu tidak bisa diambil.')
            ->assertJsonPath('data.cover.url', fn ($u) => $u !== null); // thumbnail lama tetap bisa diunduh
    }

    public function test_video_view_can_be_full_portrait_zoomed_and_moved(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual'], $auth)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();
        $id = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000], $auth)->json('data.id');

        $crop = ['mode' => 'manual', 'x' => 0.2, 'y' => 0.3, 'zoom' => 1.8];
        $this->patchJson("/api/clips/{$id}", ['crop' => $crop], $auth)->assertOk()->assertJsonPath('data.crop.zoom', 1.8);
        // Latar default (blur) dari Clip::DEFAULT_CROP ikut terbawa.
        $this->assertEquals($crop + ['bg' => 'blur'], $this->getJson("/api/internal/clips/{$id}", $this->worker())->json('clip.crop'));
        $this->assertContains(['render', $id, 'preview'], $this->dispatched);

        $this->patchJson("/api/clips/{$id}", ['crop' => ['mode' => 'fit', 'bg' => 'black']], $auth)->assertOk()
            ->assertJsonPath('data.crop.mode', 'fit')->assertJsonPath('data.crop.bg', 'black')->assertJsonPath('data.crop.zoom', 1.8);
        $this->patchJson("/api/clips/{$id}", ['crop' => ['zoom' => 4]], $auth)->assertUnprocessable();
        $this->patchJson("/api/clips/{$id}", ['crop' => ['y' => 1.5]], $auth)->assertUnprocessable();
        $this->patchJson("/api/clips/{$id}", ['crop' => ['bg' => 'pink']], $auth)->assertUnprocessable();
    }

    public function test_clip_output_can_target_instagram_facebook_or_custom_resolution(): void
    {
        $auth = $this->proWorkspaceWithChannel();
        $videoId = $this->importedVideo($auth);
        $job = $this->postJson("/api/videos/{$videoId}/process", ['analysis' => 'manual'], $auth)->json('data.id');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'video_meta', 'proxy_key' => SourceVideo::find($videoId)->storage_key], $this->worker())->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $this->worker())->assertOk();
        $clip = $this->postJson("/api/videos/{$videoId}/clips", ['start_ms' => 0, 'end_ms' => 5000], $auth)
            ->assertJsonPath('data.output.preset', 'youtube_shorts')->assertJsonPath('data.output.height', 1920);
        $id = $clip->json('data.id');
        $this->assertContains('ig_feed_portrait', array_column($clip->json('data.output_presets'), 'id'));

        $this->patchJson("/api/clips/{$id}", ['output' => ['preset' => 'ig_feed_portrait', 'width' => 99]], $auth)->assertOk()
            ->assertJsonPath('data.output', ['preset' => 'ig_feed_portrait', 'width' => 1080, 'height' => 1350, 'platform' => 'Instagram', 'name' => 'Feed 4:5']);
        $this->assertSame(['width' => 1080, 'height' => 1350], collect($this->getJson("/api/internal/clips/{$id}", $this->worker())->json('clip.output'))->only(['width', 'height'])->all());

        $this->patchJson("/api/clips/{$id}", ['output' => ['preset' => 'custom', 'width' => 1280, 'height' => 720]], $auth)->assertOk()
            ->assertJsonPath('data.output.name', '1280×720');
        $this->patchJson("/api/clips/{$id}", ['output' => ['preset' => 'custom', 'width' => 1280]], $auth)->assertUnprocessable();
        $this->patchJson("/api/clips/{$id}", ['output' => ['preset' => 'custom', 'width' => 1281, 'height' => 720]], $auth)->assertUnprocessable();
        $this->patchJson("/api/clips/{$id}", ['output' => ['preset' => 'custom', 'width' => 3840, 'height' => 240]], $auth)->assertUnprocessable();
        $this->patchJson("/api/clips/{$id}", ['output' => ['preset' => 'tiktok']], $auth)->assertUnprocessable();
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
