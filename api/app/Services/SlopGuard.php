<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * FR-META-01/02: menolak metadata generik ala "AI slop".
 * Daftar frasa bisa diperbarui tanpa deploy lewat config/quicklip.php (env QUICKLIP_BANNED_PHRASES).
 * Daftar yang sama dipakai worker (worker/quicklip/slop.py).
 */
class SlopGuard
{
    /** @return list<array{code:string,message:string}> */
    public function checkTitle(string $title): array
    {
        $issues = [];
        $lower = Str::lower($title);

        foreach (config('quicklip.banned_phrases') as $phrase) {
            if (Str::contains($lower, Str::lower($phrase))) {
                $issues[] = ['code' => 'banned_phrase', 'message' => "Frasa generik “{$phrase}”. Sebutkan topik clip-nya."];
            }
        }

        $capsWords = collect(preg_split('/\s+/u', $title))
            ->filter(fn ($w) => mb_strlen(preg_replace('/\P{L}/u', '', $w)) >= 3)
            ->filter(fn ($w) => ($letters = preg_replace('/\P{L}/u', '', $w)) === mb_strtoupper($letters))
            ->count();
        if ($capsWords > 1) {
            $issues[] = ['code' => 'all_caps', 'message' => 'Maksimal 1 kata berhuruf kapital semua.'];
        }

        if (preg_match('/[!?]{2,}/u', $title)) {
            $issues[] = ['code' => 'repeated_punctuation', 'message' => 'Hindari tanda seru/tanya berulang.'];
        }

        if ($this->emojiCount($title) > 1) {
            $issues[] = ['code' => 'emoji', 'message' => 'Maksimal 1 emoji di judul.'];
        }

        if (mb_strlen($title) > 100) {
            $issues[] = ['code' => 'too_long', 'message' => 'Judul YouTube maksimal 100 karakter.'];
        }

        return $issues;
    }

    /** @param list<string> $tags */
    public function checkHashtags(array $tags): array
    {
        $issues = [];
        if (count($tags) < 3 || count($tags) > 5) {
            $issues[] = ['code' => 'hashtag_count', 'message' => 'Pakai 3–5 hashtag yang relevan.'];
        }
        if (! collect($tags)->contains(fn ($t) => Str::lower(ltrim($t, '#')) === 'shorts')) {
            $issues[] = ['code' => 'hashtag_shorts', 'message' => 'Sertakan #Shorts.'];
        }

        return $issues;
    }

    private function emojiCount(string $s): int
    {
        return preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $s);
    }
}
