<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Sidik teks sumber (transkrip + koreksi + potongan) saat terjemahan dibuat, untuk mendeteksi terjemahan usang. */
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->string('translated_from', 40)->nullable()->after('translated_words');
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn('translated_from');
        });
    }
};
