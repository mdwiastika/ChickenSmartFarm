<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coops', function (Blueprint $table) {
            $table->string('node_id')->primary();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('coop_name');
            $table->integer('population');
            $table->date('start_date');
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coops');
    }
};
