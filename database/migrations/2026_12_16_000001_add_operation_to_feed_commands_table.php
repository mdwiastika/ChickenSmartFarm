<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feed_commands', function (Blueprint $table) {
            $table->string('operation')->default('feed');
        });
    }

    public function down(): void
    {
        Schema::table('feed_commands', function (Blueprint $table) {
            $table->dropColumn('operation');
        });
    }
};
