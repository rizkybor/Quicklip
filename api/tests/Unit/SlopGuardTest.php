<?php

namespace Tests\Unit;

use App\Services\SlopGuard;
use Tests\TestCase;

class SlopGuardTest extends TestCase
{
    public function test_flags_generic_clickbait(): void
    {
        $codes = array_column(app(SlopGuard::class)->checkTitle('Kamu TIDAK AKAN PERCAYA ini!!! 😱🔥'), 'code');

        $this->assertEqualsCanonicalizing(['banned_phrase', 'all_caps', 'repeated_punctuation', 'emoji'], $codes);
    }

    public function test_accepts_specific_title(): void
    {
        $this->assertSame([], app(SlopGuard::class)->checkTitle('Kenapa dana darurat dulu, baru investasi reksa dana'));
    }

    public function test_hashtags_need_shorts_and_3_to_5(): void
    {
        $guard = app(SlopGuard::class);
        $this->assertSame([], $guard->checkHashtags(['#Shorts', '#investasi', '#gaji']));
        $this->assertCount(2, $guard->checkHashtags(['#viral']));
    }
}
