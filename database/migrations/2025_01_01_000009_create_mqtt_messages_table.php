<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mqtt_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('topic');
            $table->text('payload');
            $table->integer('qos');
            $table->string('status');
            $table->timestamp('received_at');

            $table->index('topic');
            $table->index('status');
            $table->index('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mqtt_messages');
    }
};
