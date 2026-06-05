<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actuation_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('coop_id');
            $table->float('fuzzy_target_g');
            $table->string('servo_status');
            $table->timestamp('created_at');

            $table->foreign('coop_id')->references('node_id')->on('coops')->onDelete('cascade');
            $table->index('coop_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actuation_logs');
    }
};
