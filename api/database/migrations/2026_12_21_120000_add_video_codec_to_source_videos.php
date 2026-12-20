<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Codec video sumber (h264, hevc, vp9, av1, …) dari ffprobe, untuk info format di daftar video. */
    public function up(): void
    {
        Schema::table('source_videos', function (Blueprint $table) {
            $table->string('video_codec', 32)->nullable()->after('mime');
        });
    }

    public function down(): void
    {
        Schema::table('source_videos', function (Blueprint $table) {
            $table->dropColumn('video_codec');
        });
    }
};
