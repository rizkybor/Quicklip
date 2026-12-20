<?php

namespace Tests\Unit;

use App\Models\SourceVideo;
use PHPUnit\Framework\TestCase;

class SourceVideoFormatTest extends TestCase
{
    public function test_format_label_combines_container_and_codec(): void
    {
        $this->assertSame('MP4 · H.264', (new SourceVideo(['mime' => 'video/mp4', 'video_codec' => 'h264']))->formatLabel());
        $this->assertSame('MOV · HEVC', (new SourceVideo(['mime' => 'video/quicktime', 'video_codec' => 'hevc']))->formatLabel());
        $this->assertSame('MKV · AV1', (new SourceVideo(['mime' => 'video/x-matroska', 'video_codec' => 'av1']))->formatLabel());
        $this->assertSame('WEBM', (new SourceVideo(['original_filename' => 'rekaman.webm']))->formatLabel());
        $this->assertNull((new SourceVideo)->formatLabel());
    }
}
