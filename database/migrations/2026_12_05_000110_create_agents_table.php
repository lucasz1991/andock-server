<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('agent_id')->unique();
            $table->string('name');
            $table->string('token_hash', 64)->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('capabilities')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('agents'); }
};
