<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\Workspace;

/**
 * Template deskripsi: bawaan (config) + buatan workspace. Pengisian variabel dilakukan di
 * frontend supaya kreator bisa melihat hasilnya sebelum menyimpan; server hanya menyediakan nilainya.
 */
class DescriptionTemplates
{
    /** @var array<string, string> */
    public const VARIABLES = [
        'judul' => 'Judul clip',
        'ringkasan' => 'Ringkasan isi clip',
        'hook' => 'Kalimat pembuka clip',
        'niche' => 'Niche video (dari analisis niche)',
        'kata_kunci' => 'Kata kunci niche',
        'hashtag' => 'Hashtag clip',
        'channel' => 'Nama channel kamu',
        'sumber' => 'Kredit video asli (selalu ditambahkan otomatis)',
    ];

    /**
     * @return array{builtin: list<array{id: string, name: string, hint: string, body: string}>, custom: list<array{id: string, name: string, body: string}>, variables: array<string, string>}
     */
    public function forWorkspace(Workspace $workspace): array
    {
        return [
            'builtin' => config('quicklip.description_templates'),
            'custom' => array_values($workspace->description_templates ?? []),
            'variables' => self::VARIABLES,
        ];
    }

    /**
     * Template berdasarkan id (milik workspace dulu, lalu bawaan). Tanpa id: template pertama,
     * sama dengan pilihan awal di editor.
     *
     * @return array{id: string, name: string, body: string}|null
     */
    public function find(Workspace $workspace, ?string $id = null): ?array
    {
        $all = [...array_values($workspace->description_templates ?? []), ...config('quicklip.description_templates')];

        return $id === null ? ($all[0] ?? null) : collect($all)->firstWhere('id', $id);
    }

    /**
     * Isi variabel {nama}; baris yang memakai variabel kosong dibuang (sama dengan fillTemplate() di web).
     *
     * @param  array<string, string>  $vars
     */
    public function fill(string $body, array $vars): string
    {
        $lines = array_filter(explode("\n", $body), function (string $line) use ($vars): bool {
            preg_match_all('/\{(\w+)\}/', $line, $m);

            return ! collect($m[1])->contains(fn ($k) => array_key_exists($k, $vars) && trim((string) $vars[$k]) === '');
        });
        $text = preg_replace_callback('/\{(\w+)\}/', fn ($m) => array_key_exists($m[1], $vars) ? trim((string) $vars[$m[1]]) : $m[0], implode("\n", $lines));

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Deskripsi instan dari template, tanpa baris kredit (ditambahkan withCredit() saat disimpan).
     *
     * @param  array{body: string}  $template
     */
    public function fillFor(Clip $clip, array $template): string
    {
        $vars = $this->variablesFor($clip);
        $credit = $vars['sumber'];
        $vars['sumber'] = '';
        $text = $this->fill($template['body'], $vars);

        return $credit === '' ? $text : trim(str_replace($credit, '', $text));
    }

    /**
     * Nilai variabel untuk satu clip.
     *
     * @return array<string, string>
     */
    public function variablesFor(Clip $clip): array
    {
        $video = $clip->video;
        $workspace = $clip->workspace;
        $niche = $video?->niche ?? [];
        $hashtags = collect($clip->hashtags ?? [])->map(fn ($t) => '#'.ltrim($t, '#'));
        if (! $hashtags->contains(fn ($t) => strcasecmp($t, '#Shorts') === 0)) {
            $hashtags->push('#Shorts');
        }

        return [
            'judul' => (string) ($clip->title ?: $clip->hook),
            'ringkasan' => (string) ($clip->summary ?? ''),
            'hook' => (string) $clip->hook,
            'niche' => (string) ($niche['niche'] ?? ''),
            'kata_kunci' => implode(', ', array_slice($niche['keywords'] ?? [], 0, 5)),
            'hashtag' => $hashtags->implode(' '),
            'channel' => (string) ($workspace?->watermark_text ?: $workspace?->channels()->value('title') ?: ''),
            'sumber' => (string) ($video?->sourceCredit()['line'] ?? ''),
        ];
    }
}
