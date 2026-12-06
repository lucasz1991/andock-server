<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recordings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('device_id')->nullable();
            $table->string('name');
            $table->string('storage_path')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('bytes')->default(0);
            $table->string('sha256', 64)->nullable()->index();
            $table->decimal('duration', 12, 3)->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->string('status')->default('metadata')->index();
            $table->unsignedTinyInteger('upload_progress')->default(0);
            $table->string('reason')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('recordings'); }
};
