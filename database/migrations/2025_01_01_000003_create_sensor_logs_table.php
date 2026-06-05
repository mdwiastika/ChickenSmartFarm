<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensor_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('coop_id');
            $table->float('temperature');
            $table->float('humidity');
            $table->float('thi_value');
            $table->float('feed_weight_actual');
            $table->timestamp('created_at');

            $table->foreign('coop_id')->references('node_id')->on('coops')->onDelete('cascade');
            $table->index('coop_id');
        });

        // TimescaleDB requires the partitioning column in every unique index/PK.
        // Rebuild PK as composite (id, created_at) before converting to hypertable.
        DB::statement('ALTER TABLE sensor_logs DROP CONSTRAINT sensor_logs_pkey;');
        DB::statement('ALTER TABLE sensor_logs ADD PRIMARY KEY (id, created_at);');
        DB::statement("SELECT create_hypertable('sensor_logs', 'created_at');");
    }

    public function down(): void
    {
        Schema::dropIfExists('sensor_logs');
    }
};
