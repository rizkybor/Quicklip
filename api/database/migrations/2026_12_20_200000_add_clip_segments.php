<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clip gabungan: daftar potongan [{start_ms, end_ms}] berurutan dari video yang sama.
        Schema::table('clips', function (Blueprint $table) {
            $table->jsonb('segments')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn('segments'));
    }
};
