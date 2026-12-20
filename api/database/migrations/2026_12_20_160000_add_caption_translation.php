<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            // source = caption sesuai ucapan asli; id = terjemahan Bahasa Indonesia
            $table->string('caption_language', 8)->default('source');
            $table->jsonb('translated_words')->nullable();
            $table->string('translation_status', 16)->nullable(); // pending | done | failed
            $table->string('translation_error', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn(['caption_language', 'translated_words', 'translation_status', 'translation_error']);
        });
    }
};
