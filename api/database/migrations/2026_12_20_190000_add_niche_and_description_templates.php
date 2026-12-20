<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_videos', function (Blueprint $table) {
            $table->jsonb('niche')->nullable();
            $table->string('niche_status', 16)->nullable(); // pending | done | failed
            $table->string('niche_error', 300)->nullable();
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->jsonb('description_templates')->nullable();
        });

        // Ringkasan asli dari analisis, dipakai variabel {ringkasan} di template deskripsi.
        Schema::table('clips', function (Blueprint $table) {
            $table->text('summary')->nullable();
        });

        DB::table('clips')->whereNotNull('description')->orderBy('id')->each(function ($clip) {
            $summary = trim(preg_replace('/\n*Sumber video asli:.*$/s', '', $clip->description));
            DB::table('clips')->where('id', $clip->id)->update(['summary' => $summary ?: null]);
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn('summary'));
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('description_templates'));
        Schema::table('source_videos', fn (Blueprint $table) => $table->dropColumn(['niche', 'niche_status', 'niche_error']));
    }
};
