<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Format keluaran per clip: preset platform (YouTube Shorts, Instagram, Facebook) atau ukuran custom.
     * Null = YouTube Shorts 1080×1920.
     */
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->jsonb('output')->nullable()->after('crop');
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn('output');
        });
    }
};
