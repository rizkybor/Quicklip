<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Progres render yang sedang berjalan (0–100), dilaporkan worker untuk animasi di editor.
     */
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->unsignedTinyInteger('render_progress')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn('render_progress');
        });
    }
};
