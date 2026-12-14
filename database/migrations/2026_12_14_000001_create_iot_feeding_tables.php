<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coop_feeding_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('coop_id');
            $table->time('feed_time');
            $table->foreign('coop_id')->references('node_id')->on('coops')->cascadeOnDelete();
            $table->unique(['coop_id', 'feed_time']);
        });

        Schema::create('daily_feed_targets', function (Blueprint $table) {
            $table->id();
            $table->string('coop_id');
            $table->date('feeding_date');
            $table->unsignedSmallInteger('age_days');
            $table->unsignedInteger('population');
            $table->decimal('grams_per_bird', 8, 1);
            $table->decimal('total_grams', 14, 1);
            $table->double('temperature');
            $table->double('humidity');
            $table->string('model_version');
            $table->timestamp('sampled_at');
            $table->timestamps();
            $table->foreign('coop_id')->references('node_id')->on('coops')->cascadeOnDelete();
            $table->unique(['coop_id', 'feeding_date']);
        });

        Schema::create('feed_commands', function (Blueprint $table) {
            $table->id();
            $table->string('coop_id');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('expires_at');
            $table->decimal('target_grams', 14, 1);
            $table->string('status');
            $table->json('prediction')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
            $table->foreign('coop_id')->references('node_id')->on('coops')->cascadeOnDelete();
            $table->unique(['coop_id', 'scheduled_at']);
            $table->index(['status', 'expires_at']);
        });

        Schema::table('sensor_logs', function (Blueprint $table) {
            $table->string('boot_id', 16)->nullable();
            $table->unsignedBigInteger('sequence')->nullable();
            $table->unsignedBigInteger('sampled_at_ms')->nullable();
            $table->double('feed_weight_actual')->nullable()->change();
            $table->unique(['coop_id', 'boot_id', 'sequence', 'created_at'], 'sensor_logs_device_sample_unique');
        });
        Schema::table('feeding_logs', function (Blueprint $table) {
            $table->double('actual_feed')->nullable()->change();
            $table->double('feed_waste')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sensor_logs', function (Blueprint $table) {
            $table->dropUnique('sensor_logs_device_sample_unique');
            $table->dropColumn(['boot_id', 'sequence', 'sampled_at_ms']);
        });

        Schema::dropIfExists('feed_commands');
        Schema::dropIfExists('daily_feed_targets');
        Schema::dropIfExists('coop_feeding_schedules');
    }
};
