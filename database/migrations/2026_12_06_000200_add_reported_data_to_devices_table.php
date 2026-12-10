<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->json('info')->nullable();
            $table->timestamp('info_at')->nullable();
            $table->json('sensors')->nullable();
            $table->timestamp('sensors_at')->nullable();
            $table->json('cameras')->nullable();
            $table->timestamp('cameras_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['info', 'info_at', 'sensors', 'sensors_at', 'cameras', 'cameras_at']);
        });
    }
};
