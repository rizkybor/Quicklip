<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** FR-INGEST-02: import dari link YouTube (hanya channel milik sendiri). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_videos', function (Blueprint $table) {
            $table->string('source_url')->nullable()->after('origin');
            $table->string('source_ref', 32)->nullable()->after('source_url');          // id video YouTube
            $table->string('source_channel_id', 64)->nullable()->after('source_ref');   // channel pemilik video
            $table->timestamp('rights_confirmed_at')->nullable()->after('source_channel_id');
            $table->index(['workspace_id', 'source_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('source_videos', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'source_ref']);
            $table->dropColumn(['source_url', 'source_ref', 'source_channel_id', 'rights_confirmed_at']);
        });
    }
};
