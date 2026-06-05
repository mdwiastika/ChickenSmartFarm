<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_performance', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('coop_id');
            $table->date('date');
            $table->float('total_feed');
            $table->float('average_weight');
            $table->float('fcr');
            $table->float('mortality');

            $table->foreign('coop_id')->references('node_id')->on('coops')->onDelete('cascade');
            $table->index('coop_id');
            $table->index('date');
            $table->unique(['coop_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_performance');
    }
};
