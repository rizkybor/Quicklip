<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Tes koneksi ke penyedia AI dengan endpoint daftar model (tidak memakai token/kuota).
 */
class AiProviderCheck
{
    /**
     * @return array{ok: bool, message: string, models: list<string>}
     */
    public function listModels(string $provider, string $key, ?string $baseUrl = null): array
    {
        $base = rtrim($provider === 'compatible' ? (string) $baseUrl : (string) config("quicklip.ai_providers.{$provider}.base_url"), '/');
        if ($provider === 'compatible') {
            $this->ensurePublicUrl($base);
        }
        $http = Http::timeout(15)->acceptJson()->withoutRedirecting();
        try {
            $res = match ($provider) {
                'claude' => $http->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->get("{$base}/models", ['limit' => 100]),
                'gemini' => $http->withHeaders(['x-goog-api-key' => $key])->get("{$base}/models", ['pageSize' => 200]),
                default => $http->withToken($key)->get("{$base}/models"),
            };
        } catch (ConnectionException) {
            return ['ok' => false, 'message' => 'Tidak bisa terhubung ke penyedia. Cek base URL dan koneksi server.', 'models' => []];
        }

        if ($res->status() === 401 || $res->status() === 403) {
            return ['ok' => false, 'message' => 'Kunci API ditolak penyedia (tidak valid atau tidak punya akses).', 'models' => []];
        }
        if (! $res->successful()) {
            return ['ok' => false, 'message' => "Penyedia membalas HTTP {$res->status()}.", 'models' => []];
        }

        $models = match ($provider) {
            'gemini' => collect($res->json('models', []))
                ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
                ->map(fn ($m) => str_replace('models/', '', (string) $m['name'])),
            default => collect($res->json('data', []))->pluck('id'),
        };
        $models = $models->filter(fn ($m) => is_string($m) && preg_match('/^[A-Za-z0-9._:\/\-]{1,120}$/', $m))->sort()->values()->take(200)->all();

        return ['ok' => true, 'message' => count($models).' model tersedia.', 'models' => $models];
    }

    /**
     * Base URL custom harus https dan mengarah ke internet publik (cegah SSRF ke jaringan internal).
     */
    public function ensurePublicUrl(?string $url): void
    {
        $host = parse_url((string) $url, PHP_URL_HOST);
        $scheme = parse_url((string) $url, PHP_URL_SCHEME);
        $ips = $host ? (filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: [])) : [];
        $public = $ips && collect($ips)->every(fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        if ($scheme !== 'https' || ! $public) {
            throw ValidationException::withMessages(['base_url' => 'Base URL harus https dan mengarah ke server publik.']);
        }
    }
}
