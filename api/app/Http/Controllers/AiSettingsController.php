<?php

namespace App\Http\Controllers;

use App\Services\AiProviderCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan AI workspace: penyedia (Claude, Gemini, GPT, kompatibel OpenAI), model, dan kunci API.
 * Kunci disimpan terenkripsi dan tidak pernah dikirim kembali ke browser.
 */
class AiSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function update(Request $request, AiProviderCheck $check): JsonResponse
    {
        $this->ensureManager($request);
        $data = $this->validated($request);
        $ws = $this->workspace();
        $current = $ws->ai_settings ?? [];

        if ($data['provider'] === 'server') {
            $ws->update(['ai_settings' => null]);

            return response()->json($this->payload());
        }
        // Kunci kosong = pakai kunci tersimpan (hanya bila penyedianya sama).
        $key = $data['api_key'] ?? null;
        if (! $key && ($current['provider'] ?? null) === $data['provider']) {
            $key = $current['api_key'] ?? null;
        }
        if (! $key) {
            throw ValidationException::withMessages(['api_key' => 'Masukkan kunci API.']);
        }
        if (empty($data['model']) && ! config("quicklip.ai_providers.{$data['provider']}.default_model")) {
            throw ValidationException::withMessages(['model' => 'Pilih atau ketik nama model. Klik "Tes koneksi" untuk melihat daftarnya.']);
        }
        if ($data['provider'] === 'compatible') {
            $check->ensurePublicUrl($data['base_url']);
        }

        $ws->update(['ai_settings' => [
            'provider' => $data['provider'],
            'model' => $data['model'] ?? config("quicklip.ai_providers.{$data['provider']}.default_model"),
            'api_key' => $key,
            'base_url' => $data['provider'] === 'compatible' ? rtrim($data['base_url'], '/') : null,
            'updated_at' => now()->toIso8601String(),
        ]]);

        return response()->json($this->payload());
    }

    /** Kembali ke AI bawaan server dan hapus kunci tersimpan. */
    public function destroy(Request $request): JsonResponse
    {
        $this->ensureManager($request);
        $this->workspace()->update(['ai_settings' => null]);

        return response()->json($this->payload());
    }

    /** Tes kunci: ambil daftar model dari penyedia (tanpa memakai token). */
    public function test(Request $request, AiProviderCheck $check): JsonResponse
    {
        $this->ensureManager($request);
        $data = $this->validated($request);
        abort_if($data['provider'] === 'server', 422, 'Pilih penyedia dulu.');
        $current = $this->workspace()->ai_settings ?? [];
        $key = $data['api_key'] ?? (($current['provider'] ?? null) === $data['provider'] ? ($current['api_key'] ?? null) : null);
        if (! $key) {
            throw ValidationException::withMessages(['api_key' => 'Masukkan kunci API.']);
        }

        return response()->json($check->listModels($data['provider'], $key, $data['base_url'] ?? null));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'provider' => ['required', Rule::in(array_keys(config('quicklip.ai_providers')))],
            'api_key' => ['nullable', 'string', 'max:400', 'regex:/^[\x21-\x7E]+$/'],
            'model' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._:\/\-]+$/'],
            'base_url' => ['exclude_unless:provider,compatible', 'required', 'url:https', 'max:255'],
        ], [
            'api_key.regex' => 'Kunci API berisi karakter yang tidak valid (spasi?).',
            'model.regex' => 'Nama model hanya boleh huruf, angka, titik, titik dua, garis miring, dan tanda hubung.',
            'base_url.required' => 'Isi base URL penyedia.',
            'base_url.url' => 'Base URL harus alamat https://.',
        ]);
    }

    /** Hanya pemilik/admin workspace yang boleh melihat atau mengubah kunci. */
    private function ensureManager(Request $request): void
    {
        abort_unless(in_array($request->attributes->get('workspace_role'), ['owner', 'admin'], true), 403,
            'Hanya pemilik atau admin workspace yang bisa mengatur AI.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'settings' => $this->workspace()->aiSummary(),
            'providers' => collect(config('quicklip.ai_providers'))->map(fn ($p, $id) => ['id' => $id] + $p)->values(),
        ];
    }
}
