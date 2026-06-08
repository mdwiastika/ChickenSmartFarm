<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_status_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('coop_id');
            $table->string('node_id');
            $table->string('connection_status');
            $table->string('power_status');
            $table->timestamp('last_seen');

            $table->foreign('coop_id')->references('node_id')->on('coops')->onDelete('cascade');
            $table->index('coop_id');
            $table->index('node_id');
            $table->index('connection_status');
        });

        DB::statement('ALTER TABLE device_status_logs DROP CONSTRAINT device_status_logs_pkey;');
        DB::statement('ALTER TABLE device_status_logs ADD PRIMARY KEY (id, last_seen);');
        DB::statement("SELECT create_hypertable('device_status_logs', 'last_seen');");
    }

    public function down(): void
    {
        Schema::dropIfExists('device_status_logs');
    }
};
