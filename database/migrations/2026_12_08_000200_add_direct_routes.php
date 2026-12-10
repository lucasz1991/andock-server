<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A phone can report to the server by itself (app "Andock Mobil"), next to or instead of the
 * computer it is attached to. It enrols as an agent of its own kind with a one-time pairing code.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('kind', 20)->default('computer');
            // The one device a phone agent may report: itself.
            $table->string('device_key')->nullable();
            // Names the installation of the app, so a phone that pairs again leaves no second access behind.
            $table->string('install_id', 80)->nullable();
        });
        Schema::create('pairing_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            // Set when the code belongs to a device a computer already reports; empty for a new device.
            $table->string('device_key')->nullable();
            $table->string('name')->nullable();
            $table->string('code_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pairing_codes');
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn(['kind', 'device_key', 'install_id']);
        });
    }
};
