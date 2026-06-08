<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        });

        DB::statement('ALTER TABLE actuation_logs DROP CONSTRAINT actuation_logs_pkey;');
        DB::statement('ALTER TABLE actuation_logs ADD PRIMARY KEY (id, created_at);');
        DB::statement("SELECT create_hypertable('actuation_logs', 'created_at');");
    }

    public function down(): void
    {
        Schema::dropIfExists('actuation_logs');
    }
};
