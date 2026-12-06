<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('device_id');
            $table->string('serial')->nullable();
            $table->string('name')->nullable();
            $table->string('model')->nullable();
            $table->string('state')->nullable();
            $table->string('connection')->nullable();
            $table->string('host')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->unique(['agent_id', 'device_id']);
        });
    }

    public function down(): void { Schema::dropIfExists('devices'); }
};
