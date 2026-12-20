<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deskripsi otomatis per clip: ditulis Claude bila tersambung, kalau tidak diisi dari template.
     */
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->string('description_status', 16)->nullable()->after('description'); // processing | done | failed
            $table->string('description_source', 16)->nullable()->after('description_status'); // ai | template
            $table->string('description_error', 300)->nullable()->after('description_source');
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn(['description_status', 'description_source', 'description_error']);
        });
    }
};
