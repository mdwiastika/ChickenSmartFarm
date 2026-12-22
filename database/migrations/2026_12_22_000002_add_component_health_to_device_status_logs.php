<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_status_logs', function (Blueprint $table) {
            $table->json('component_health')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('device_status_logs', function (Blueprint $table) {
            $table->dropColumn('component_health');
        });
    }
};
