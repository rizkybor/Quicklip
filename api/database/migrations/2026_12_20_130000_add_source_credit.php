<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kredit pemilik video asli untuk clip dari link YouTube. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_videos', function (Blueprint $table) {
            $table->string('source_channel_title')->nullable()->after('source_channel_id');
        });
        Schema::table('clips', function (Blueprint $table) {
            // Tampilkan watermark "Sumber: …" di video. Kredit di deskripsi selalu ada, tidak bisa dimatikan.
            $table->boolean('source_credit')->default(false)->after('crop');
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $t) => $t->dropColumn('source_credit'));
        Schema::table('source_videos', fn (Blueprint $t) => $t->dropColumn('source_channel_title'));
    }
};
