<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeding_logs', function (Blueprint $table) {
            $table->decimal('opening_feed_grams', 9, 1)->nullable();
            $table->decimal('leftover_feed_grams', 9, 1)->nullable();
            $table->decimal('discarded_feed_grams', 9, 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feeding_logs', function (Blueprint $table) {
            $table->dropColumn(['opening_feed_grams', 'leftover_feed_grams', 'discarded_feed_grams']);
        });
    }
};
