<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('recordings', function (Blueprint $table) {
            // Identifies the file in the computer's local archive: "<device>/<file name>".
            $table->string('local_key', 500)->nullable();
            $table->index(['agent_id', 'local_key']);
            $table->index(['site_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('recordings', function (Blueprint $table) {
            $table->dropIndex(['agent_id', 'local_key']);
            $table->dropIndex(['site_id', 'recorded_at']);
            $table->dropColumn('local_key');
        });
    }
};
