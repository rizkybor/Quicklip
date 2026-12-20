<?php

namespace Tests\Feature;

use App\Models\Clip;
use App\Models\SourceVideo;
use App\Models\User;
use App\Services\Pipeline;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuicklipFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $dispatched = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        Storage::fake('media');
        Queue::fake();
        $this->dispatched = [];
        $this->app->instance(Pipeline::class, new class($this->dispatched) extends Pipeline
        {
            public function __construct(private array &$log) {}

            public function dispatchJob($job): void
            {
                $this->log[] = ['job', $job->id];
            }

            public function dispatchRender($clip, string $quality): void
            {
                $this->log[] = ['render', $clip->id, $quality];
            }
        });
    }

    private function register(string $email = 'kreator@example.com'): array
    {
        $res = $this->postJson('/api/auth/register', ['name' => 'Sari Kreator', 'email' => $email, 'password' => 'rahasia123'])
            ->assertCreated();

        return ['Authorization' => 'Bearer '.$res->json('token')];
    }

    private function uploadSample(array $auth): string
    {
        $bytes = file_get_contents(base_path('tests/fixtures/sample.mp4'));
        $init = $this->postJson('/api/uploads', ['filename' => 'podcast_eps_41.mp4', 'size' => strlen($bytes)], $auth)->assertCreated();
        $id = $init->json('video.id');
        $chunk = $init->json('chunk_bytes');

        foreach (str_split($bytes, $chunk) as $i => $part) {
            $this->call('POST', "/api/uploads/{$id}/chunks?index={$i}", [], [], [], $this->transformHeadersToServerVars($auth + ['Content-Type' => 'application/octet-stream']), $part)->assertOk();
        }
        $this->postJson("/api/uploads/{$id}/complete", [], $auth)
            ->assertOk()
            ->assertJsonPath('data.status', 'uploaded')
            ->assertJsonPath('data.duration_sec', 5)
            ->assertJsonPath('data.credit_cost', 1);

        return $id;
    }

    public function test_register_creates_free_workspace_with_monthly_credits(): void
    {
        $auth = $this->register();

        $this->getJson('/api/me', $auth)
            ->assertOk()
            ->assertJsonPath('workspace.plan.code', 'free')
            ->assertJsonPath('workspace.credit_balance', 30)
            ->assertJsonPath('workspace.role', 'owner');
    }

    public function test_upload_process_and_refund_on_failure_once(): void
    {
        $auth = $this->register();
        $id = $this->uploadSample($auth);

        $job = $this->postJson("/api/videos/{$id}/process", ['duration' => '30-60', 'max_clips' => 5], $auth)
            ->assertStatus(202)->assertJsonCount(5, 'data.steps')->json('data.id');
        $this->assertSame([['job', $job]], $this->dispatched);
        $this->getJson('/api/workspace', $auth)->assertJsonPath('data.credit_balance', 29);

        $worker = ['X-Worker-Secret' => 'test-secret'];
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'failed', 'error' => 'GPU mati'], $worker)->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'failed', 'error' => 'GPU mati'], $worker)->assertOk();

        $this->getJson('/api/workspace', $auth)->assertJsonPath('data.credit_balance', 30);
        $this->assertSame(['grant', 'consume', 'refund'], array_reverse($this->getJson('/api/billing/ledger', $auth)->json('data.*.reason')));
    }

    public function test_worker_endpoints_require_secret(): void
    {
        $this->getJson('/api/internal/jobs/'.str()->uuid())->assertUnauthorized();
    }

    public function test_successful_job_stores_transcript_and_clips(): void
    {
        $auth = $this->register();
        $id = $this->uploadSample($auth);
        $job = $this->postJson("/api/videos/{$id}/process", ['duration' => '15-30', 'max_clips' => 3], $auth)->json('data.id');
        $worker = ['X-Worker-Secret' => 'test-secret'];

        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'step', 'step' => 'ingest', 'status' => 'running', 'progress' => 10], $worker)->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'transcript', 'language' => 'id', 'words' => [
            ['w' => 'Halo', 's' => 0, 'e' => 400, 'sp' => 0, 'c' => 0.98], ['w' => 'semua', 's' => 450, 'e' => 900, 'sp' => 0, 'c' => 0.6],
        ]], $worker)->assertOk();
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'clips', 'clips' => [
            ['start_ms' => 0, 'end_ms' => 4800, 'viral_score' => 88, 'hook' => 'Halo semua', 'title' => 'Pembuka podcast', 'hashtags' => ['#Shorts', '#podcast', '#investasi']],
            ['start_ms' => 0, 'end_ms' => 4000, 'viral_score' => 22, 'hook' => 'Kandidat lemah'],
        ]], $worker)->assertOk()->assertJsonCount(2, 'clips');
        $this->postJson("/api/internal/jobs/{$job}/events", ['type' => 'completed'], $worker)->assertOk();

        $this->getJson("/api/videos/{$id}", $auth)->assertJsonPath('data.status', 'ready');
        $clips = $this->getJson("/api/videos/{$id}/clips", $auth)->assertOk()->json('data');
        $this->assertSame([88, 22], array_column($clips, 'viral_score'));
        $this->assertSame([true, false], array_column($clips, 'visible'));

        $this->getJson("/api/clips/{$clips[0]['id']}", $auth)->assertOk()->assertJsonCount(2, 'data.words');
    }

    public function test_editing_clip_marks_edited_and_requeues_preview_without_credits(): void
    {
        [$auth, $clip] = $this->clipFixture();

        $this->patchJson("/api/clips/{$clip->id}", ['start_ms' => 1000, 'caption_template' => 'karaoke', 'caption_overrides' => ['0' => 'Halo!']], $auth)
            ->assertOk()
            ->assertJsonPath('data.edited', true)
            ->assertJsonPath('data.final_ready', false)
            ->assertJsonPath('data.caption_template', 'karaoke');

        $this->assertContains(['render', $clip->id, 'preview'], $this->dispatched);
        $this->getJson('/api/workspace', $auth)->assertJsonPath('data.credit_balance', 30);
    }

    public function test_publish_rules_plan_slop_and_daily_limit(): void
    {
        [$auth, $clip] = $this->clipFixture();

        $this->postJson('/api/channels', ['title' => 'Ngobrol Duit'], $auth)->assertForbidden();
        $this->postJson('/api/billing/checkout', ['plan' => 'pro'], $auth)->assertOk()->assertJsonPath('data.plan.code', 'pro');
        $this->getJson('/api/workspace', $auth)->assertJsonPath('data.credit_balance', 630);
        // Render final lama (Free: 720p + watermark) harus dirender ulang setelah upgrade.
        $this->assertTrue($clip->fresh()->final_stale);
        $channel = $this->postJson('/api/channels', ['title' => 'Ngobrol Duit'], $auth)->assertCreated()->json('data.id');

        $payload = ['youtube_channel_id' => $channel, 'privacy' => 'public', 'tags' => ['#Shorts', '#investasi', '#gaji']];

        $this->postJson("/api/clips/{$clip->id}/publications", $payload + ['title' => 'Kamu TIDAK AKAN PERCAYA ini!!!'], $auth)
            ->assertStatus(422)->assertJsonPath('code', 'slop_warnings');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/clips/{$clip->id}/publications", $payload + ['title' => "Gaji pertama untuk dana darurat bagian {$i}"], $auth)->assertCreated();
        }
        $this->postJson("/api/clips/{$clip->id}/publications", $payload + ['title' => 'Gaji pertama untuk dana darurat bagian 6'], $auth)
            ->assertStatus(422)->assertJsonValidationErrors('publish_at');
    }

    public function test_other_workspace_cannot_access_video(): void
    {
        $auth = $this->register();
        $id = $this->uploadSample($auth);
        $other = $this->register('lain@example.com');
        $this->app['auth']->forgetGuards(); // guard menyimpan user antar-request dalam satu tes

        $this->getJson("/api/videos/{$id}", $other)->assertNotFound();
    }

    private function clipFixture(): array
    {
        $auth = $this->register();
        $user = User::where('email', 'kreator@example.com')->first();
        $video = SourceVideo::create([
            'workspace_id' => $user->current_workspace_id, 'uploaded_by' => $user->id, 'title' => 'Eps 41',
            'status' => 'ready', 'duration_sec' => 120,
        ]);
        $video->transcript()->create(['words' => [['w' => 'Halo', 's' => 1200, 'e' => 1500, 'sp' => 0, 'c' => 1]]]);
        $clip = Clip::create([
            'workspace_id' => $video->workspace_id, 'source_video_id' => $video->id, 'start_ms' => 0, 'end_ms' => 30000,
            'viral_score' => 80, 'hook' => 'Gaji pertama', 'final_key' => 'x.mp4', 'final_stale' => false,
        ]);

        return [$auth, $clip];
    }
}
