<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pustaka backsound per workspace (diunggah user; hak pakai tanggung jawab user).
        Schema::create('music_tracks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('storage_key');
            $table->unsignedInteger('duration_sec');
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();
            $table->index('workspace_id');
        });

        Schema::table('clips', function (Blueprint $table) {
            $table->foreignUuid('music_track_id')->nullable()->constrained('music_tracks')->nullOnDelete();
            $table->unsignedTinyInteger('music_volume')->default(25);   // 0–100 (%)
            $table->unsignedTinyInteger('source_volume')->default(100); // suara asli video, 0–100 (%)
            $table->unsignedInteger('music_offset_ms')->default(0);     // mulai dari detik ke-n lagu
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('music_track_id');
            $table->dropColumn(['music_volume', 'source_volume', 'music_offset_ms']);
        });
        Schema::dropIfExists('music_tracks');
    }
};
