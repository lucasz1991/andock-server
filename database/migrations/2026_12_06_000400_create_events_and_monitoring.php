<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 200)->nullable();
            $table->string('area', 120)->nullable();
            $table->json('kinds');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('recording_key', 500)->nullable();
            $table->timestamps();
            $table->index(['site_id', 'started_at']);
        });
        Schema::table('devices', function (Blueprint $table) {
            $table->json('monitoring')->nullable();
            $table->timestamp('monitoring_at')->nullable();
        });
        Schema::table('agents', function (Blueprint $table) {
            $table->json('vision')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_events')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
        Schema::table('devices', fn (Blueprint $table) => $table->dropColumn(['monitoring', 'monitoring_at']));
        Schema::table('agents', fn (Blueprint $table) => $table->dropColumn('vision'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_events'));
    }
};
