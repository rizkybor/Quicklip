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
