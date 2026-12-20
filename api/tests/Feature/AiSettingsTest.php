<?php

namespace Tests\Feature;

use App\Models\ProcessingJob;
use App\Models\SourceVideo;
use App\Models\Workspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        Storage::fake('media');
        config(['quicklip.worker_secret' => 'test-secret']);
    }

    /**
     * @return array<string, string>
     */
    private function owner(): array
    {
        $token = $this->postJson('/api/auth/register', ['name' => 'Sari', 'email' => 'sari@example.com', 'password' => 'rahasia123'])->json('token');

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_default_uses_server_ai_and_key_is_stored_encrypted_and_never_returned(): void
    {
        $auth = $this->owner();
        $this->getJson('/api/workspace/ai', $auth)->assertOk()->assertJsonPath('settings.provider', 'server')
            ->assertJsonPath('settings.has_key', false);

        $res = $this->putJson('/api/workspace/ai', ['provider' => 'gemini', 'api_key' => 'AIzaSy-rahasia-1234', 'model' => 'gemini-pro-latest'], $auth)
            ->assertOk()->assertJsonPath('settings.provider', 'gemini')->assertJsonPath('settings.key_hint', '••••1234');
        $this->assertStringNotContainsString('rahasia', $res->getContent());
        $this->assertStringNotContainsString('rahasia', $this->getJson('/api/me', $auth)->getContent());
        $this->assertStringNotContainsString('rahasia', (string) DB::table('workspaces')->value('ai_settings'));

        // ganti model tanpa mengetik ulang kunci
        $this->putJson('/api/workspace/ai', ['provider' => 'gemini', 'model' => 'gemini-flash-latest'], $auth)->assertOk()
            ->assertJsonPath('settings.model', 'gemini-flash-latest')->assertJsonPath('settings.has_key', true);
        $this->putJson('/api/workspace/ai', ['provider' => 'gemini', 'model' => ''], $auth)->assertJsonValidationErrors('model');
        // ganti penyedia wajib kunci baru
        $this->putJson('/api/workspace/ai', ['provider' => 'openai', 'model' => 'gpt-x'], $auth)->assertJsonValidationErrors('api_key');

        $this->deleteJson('/api/workspace/ai', [], $auth)->assertOk()->assertJsonPath('settings.provider', 'server');
        $this->assertNull(Workspace::first()->ai_settings);
    }

    public function test_worker_receives_workspace_ai_config_in_job_context(): void
    {
        $auth = $this->owner();
        $this->putJson('/api/workspace/ai', ['provider' => 'claude', 'api_key' => 'sk-ant-xyz9'], $auth)->assertOk()
            ->assertJsonPath('settings.model', 'claude-opus-5-5');
        $ws = Workspace::first();
        $video = SourceVideo::create(['workspace_id' => $ws->id, 'uploaded_by' => $ws->owner_id, 'origin' => 'upload', 'title' => 'x', 'status' => 'ready']);
        $job = ProcessingJob::create(['workspace_id' => $ws->id, 'source_video_id' => $video->id, 'status' => 'queued', 'settings' => []]);

        $this->getJson("/api/internal/jobs/{$job->id}", ['X-Worker-Secret' => 'test-secret'])->assertOk()
            ->assertJsonPath('ai.provider', 'claude')->assertJsonPath('ai.api_key', 'sk-ant-xyz9')
            ->assertJsonPath('ai.base_url', 'https://api.anthropic.com/v1');
    }

    public function test_connection_test_lists_models_and_reports_rejected_keys(): void
    {
        Http::fake([
            'api.openai.com/v1/models' => Http::response(['data' => [['id' => 'model-b'], ['id' => 'model-a'], ['id' => 'bad id!']]]),
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400),
            'api.anthropic.com/*' => Http::response([], 401),
        ]);
        $auth = $this->owner();

        $this->postJson('/api/workspace/ai/test', ['provider' => 'openai', 'api_key' => 'sk-test'], $auth)->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('models', ['model-a', 'model-b']);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk-test'));
        $this->postJson('/api/workspace/ai/test', ['provider' => 'claude', 'api_key' => 'salah'], $auth)->assertOk()
            ->assertJsonPath('ok', false);
        $this->postJson('/api/workspace/ai/test', ['provider' => 'gemini', 'api_key' => 'salah'], $auth)->assertJsonPath('ok', false);
    }

    public function test_custom_base_url_must_be_public_https(): void
    {
        $auth = $this->owner();
        foreach (['http://api.example.com/v1', 'https://127.0.0.1/v1', 'https://10.0.0.5/v1', 'https://169.254.169.254/latest', 'https://localhost/v1'] as $url) {
            $this->putJson('/api/workspace/ai', ['provider' => 'compatible', 'api_key' => 'k-1', 'model' => 'm', 'base_url' => $url], $auth)
                ->assertJsonValidationErrors('base_url');
        }
        $this->putJson('/api/workspace/ai', ['provider' => 'compatible', 'api_key' => 'k-1', 'model' => 'm', 'base_url' => 'https://1.1.1.1/v1/'], $auth)
            ->assertOk()->assertJsonPath('settings.base_url', 'https://1.1.1.1/v1');
    }

    public function test_only_owner_or_admin_can_change_ai_settings(): void
    {
        $auth = $this->owner();
        $ws = Workspace::first();
        DB::table('workspace_members')->where('workspace_id', $ws->id)->update(['role' => 'editor']);

        $this->putJson('/api/workspace/ai', ['provider' => 'openai', 'api_key' => 'sk-1', 'model' => 'm'], $auth)->assertForbidden();
        $this->postJson('/api/workspace/ai/test', ['provider' => 'openai', 'api_key' => 'sk-1'], $auth)->assertForbidden();
    }
}
