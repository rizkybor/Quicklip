<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Watermark channel milik kreator (mis. "@NgobrolDuit"), bisa dimatikan per clip. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('watermark_text', 40)->nullable();
            $table->boolean('watermark_default')->default(true); // aktif otomatis di clip baru
        });
        Schema::table('clips', function (Blueprint $table) {
            $table->boolean('channel_watermark')->default(false)->after('source_credit');
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $t) => $t->dropColumn('channel_watermark'));
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn(['watermark_text', 'watermark_default']));
    }
};
