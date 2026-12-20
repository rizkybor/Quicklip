<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dubbing manual: kreator mengunggah rekaman suara; worker mentranskripsi rekaman itu
        // (dan menerjemahkannya ke Bahasa Indonesia bila perlu) untuk dijadikan caption.
        Schema::table('clips', function (Blueprint $table) {
            $table->boolean('dub_enabled')->default(false);
            $table->string('dub_status', 16)->nullable(); // processing | done | failed
            $table->string('dub_error', 300)->nullable();
            $table->string('dub_key')->nullable();
            $table->string('dub_name', 160)->nullable();
            $table->unsignedInteger('dub_duration_ms')->nullable();
            $table->unsignedInteger('dub_offset_ms')->default(0);   // mulai dubbing di detik ke-n clip
            $table->unsignedTinyInteger('dub_source_volume')->default(15); // suara asli saat dubbing (%)
            $table->string('dub_language', 8)->nullable();
            $table->jsonb('dub_words')->nullable();        // transkrip rekaman, waktu relatif ke awal rekaman
            $table->jsonb('dub_translated_words')->nullable(); // terjemahan Indonesia (jika rekaman bukan bahasa Indonesia)
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn([
            'dub_enabled', 'dub_status', 'dub_error', 'dub_key', 'dub_name', 'dub_duration_ms', 'dub_offset_ms',
            'dub_source_volume', 'dub_language', 'dub_words', 'dub_translated_words',
        ]));
    }
};
