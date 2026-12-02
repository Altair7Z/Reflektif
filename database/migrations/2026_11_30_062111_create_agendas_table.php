<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('agendas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('period', 20)->default('daily'); // daily, weekly
            $table->date('scheduled_date')->nullable();
            $table->time('scheduled_time')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->string('google_event_id', 255)->nullable();
            $table->string('google_sync_status', 20)->default('local'); // local, synced, failed
            $table->timestamps();

            $table->index(['user_id', 'period', 'scheduled_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agendas');
    }
};
