<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuzzy_rules', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('age_phase');
            $table->integer('thi_level');
            $table->integer('target_feed');
            $table->float('multiplier');
            $table->text('description');

            $table->index(['age_phase', 'thi_level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuzzy_rules');
    }
};
