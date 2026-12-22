<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coops', function (Blueprint $table) {
            $table->json('device_settings')->nullable();
        });

        Schema::table('feed_commands', function (Blueprint $table) {
            $table->json('parameters')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feed_commands', function (Blueprint $table) {
            $table->dropColumn('parameters');
        });

        Schema::table('coops', function (Blueprint $table) {
            $table->dropColumn('device_settings');
        });
    }
};
