<?php

namespace Tests\Feature;

use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        Storage::fake('media');
    }

    /**
     * @return array<string, string>
     */
    private function register(string $email = 'sari@example.com'): array
    {
        $token = $this->postJson('/api/auth/register', ['name' => 'Sari', 'email' => $email, 'password' => 'rahasia123'])
            ->assertCreated()->json('token');

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/plans')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_login_tokens_expire_after_thirty_days(): void
    {
        $auth = $this->register();
        $this->getJson('/api/me', $auth)->assertOk();

        $this->travel(31)->days();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', $auth)->assertUnauthorized();
    }

    public function test_payment_simulation_is_off_unless_enabled(): void
    {
        $auth = $this->register();
        config(['quicklip.payment_mock' => false]);

        $this->postJson('/api/billing/checkout', ['plan' => 'agency'], $auth)->assertStatus(501);
        $this->getJson('/api/me', $auth)->assertJsonPath('workspace.plan.code', 'free');
    }

    public function test_parallel_uploads_are_capped_and_chunk_index_validated(): void
    {
        $auth = $this->register();
        $ids = [];
        foreach (range(1, 3) as $i) {
            $ids[] = $this->postJson('/api/uploads', ['filename' => "v{$i}.mp4", 'size' => 1000], $auth)->assertCreated()->json('video.id');
        }
        $this->postJson('/api/uploads', ['filename' => 'v4.mp4', 'size' => 1000], $auth)->assertStatus(429);

        $this->call('POST', "/api/uploads/{$ids[0]}/chunks?index=-1", [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => $auth['Authorization']], 'abc')
            ->assertUnprocessable();
    }

    public function test_uploads_abandoned_for_a_day_are_cleaned_up(): void
    {
        $auth = $this->register();
        $id = $this->postJson('/api/uploads', ['filename' => 'v.mp4', 'size' => 1000], $auth)->json('video.id');

        $this->travel(25)->hours();
        $this->artisan('quicklip:prune-sources')->assertSuccessful();

        $this->assertDatabaseHas('source_videos', ['id' => $id, 'status' => 'failed']);
        $this->postJson('/api/uploads', ['filename' => 'baru.mp4', 'size' => 1000], $this->register('lain@example.com'))->assertCreated();
    }

    public function test_members_cannot_reach_another_workspace_clip_or_video(): void
    {
        $owner = $this->register();
        $videoId = $this->postJson('/api/uploads', ['filename' => 'v.mp4', 'size' => 1000], $owner)->json('video.id');

        $stranger = $this->register('orang@example.com');
        $this->app['auth']->forgetGuards(); // guard menyimpan user request sebelumnya di dalam satu test
        $this->getJson("/api/videos/{$videoId}", $stranger)->assertNotFound();
        $this->postJson("/api/uploads/{$videoId}/complete", [], $stranger)->assertNotFound();
    }

    public function test_profile_can_be_updated_and_email_change_needs_password(): void
    {
        $auth = $this->register();
        $this->getJson('/api/profile', $auth)->assertOk()->assertJsonPath('user.email', 'sari@example.com')
            ->assertJsonPath('memberships.0.role', 'owner')->assertJsonPath('sessions.0.current', true);

        $this->patchJson('/api/profile', ['name' => 'Sari Dewi'], $auth)->assertOk()->assertJsonPath('user.name', 'Sari Dewi');
        $this->patchJson('/api/profile', ['email' => 'baru@example.com'], $auth)->assertJsonValidationErrors('current_password');
        $this->patchJson('/api/profile', ['email' => 'baru@example.com', 'current_password' => 'salah123'], $auth)->assertJsonValidationErrors('current_password');
        $this->patchJson('/api/profile', ['email' => 'baru@example.com', 'current_password' => 'rahasia123'], $auth)->assertOk()
            ->assertJsonPath('user.email', 'baru@example.com');
    }

    public function test_password_change_requires_strong_password_and_signs_out_other_devices(): void
    {
        $auth = $this->register();
        $other = ['Authorization' => 'Bearer '.$this->postJson('/api/auth/login', ['email' => 'sari@example.com', 'password' => 'rahasia123'])->json('token')];

        $this->putJson('/api/profile/password', ['current_password' => 'rahasia123', 'password' => 'pendek', 'password_confirmation' => 'pendek'], $auth)
            ->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/password', ['current_password' => 'rahasia123', 'password' => 'hanyahuruf', 'password_confirmation' => 'hanyahuruf'], $auth)
            ->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/password', ['current_password' => 'rahasia123', 'password' => 'Baru2026aman', 'password_confirmation' => 'Baru2026aman'], $auth)
            ->assertOk()->assertJsonCount(1, 'sessions');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', $other)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', $auth)->assertOk();
        $this->postJson('/api/auth/login', ['email' => 'sari@example.com', 'password' => 'Baru2026aman'])->assertOk();
    }

    public function test_sessions_can_be_revoked_but_only_your_own(): void
    {
        $auth = $this->register();
        $this->postJson('/api/auth/login', ['email' => 'sari@example.com', 'password' => 'rahasia123'])->assertOk();
        $sessions = $this->getJson('/api/profile', $auth)->json('sessions');
        $this->assertCount(2, $sessions);
        $otherId = collect($sessions)->firstWhere('current', false)['id'];

        $stranger = $this->register('orang@example.com');
        $this->app['auth']->forgetGuards();
        $this->deleteJson("/api/profile/sessions/{$otherId}", [], $stranger)->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->deleteJson("/api/profile/sessions/{$otherId}", [], $auth)->assertNoContent();
        $this->getJson('/api/profile', $auth)->assertJsonCount(1, 'sessions');
        $this->deleteJson('/api/profile/sessions', [], $auth)->assertNoContent();
    }
}
