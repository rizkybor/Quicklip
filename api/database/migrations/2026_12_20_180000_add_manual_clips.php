<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            // true = titik mulai/akhir dipilih kreator sendiri (bukan hasil analisis); tidak ikut terhapus saat proses ulang.
            $table->boolean('manual')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn('manual'));
    }
};
