<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Thumbnail (cover) buatan pengguna: frame pilihan + teks judul dengan salah satu gaya.
     * Terpisah dari thumbnail_key, yang hanya poster pratinjau otomatis.
     */
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->json('cover_settings')->nullable();
            $table->string('cover_status', 16)->nullable();
            $table->string('cover_error', 300)->nullable();
            $table->string('cover_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn(['cover_settings', 'cover_status', 'cover_error', 'cover_key']);
        });
    }
};
