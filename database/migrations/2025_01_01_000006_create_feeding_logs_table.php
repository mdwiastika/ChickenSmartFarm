<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feeding_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('coop_id');
            $table->float('target_feed');
            $table->float('actual_feed');
            $table->float('feed_waste');
            $table->string('status');
            $table->timestamp('timestamp');

            $table->foreign('coop_id')->references('node_id')->on('coops')->onDelete('cascade');
            $table->index('coop_id');
            $table->index('timestamp');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feeding_logs');
    }
};
