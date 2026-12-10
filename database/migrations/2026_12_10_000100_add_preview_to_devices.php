<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The newest still picture of a watched phone, so the web shows what the camera sees without a live stream.
 * Only one per route is kept; the file lies on the private disk.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->string('preview_path')->nullable();
            $table->timestamp('preview_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['preview_path', 'preview_at']);
        });
    }
};
