<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lama thumbnail ditampilkan di awal video (ms, 0 = tidak). Menutupi video, durasi clip tetap.
     */
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->unsignedSmallInteger('cover_intro_ms')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn('cover_intro_ms');
        });
    }
};
