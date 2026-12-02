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
        Schema::table('moderation_actions', function (Blueprint $table) {
            // 1. Lepas foreign key lama
            $table->dropForeign(['actor_user_id']);
            // 2. Ubah tipe kolom menjadi nullable
            $table->unsignedBigInteger('actor_user_id')->nullable()->change();
            // 3. Pasang foreign key baru dengan nullOnDelete
            $table->foreign('actor_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('moderation_actions', function (Blueprint $table) {
            // 1. Lepas foreign key nullOnDelete
            $table->dropForeign(['actor_user_id']);
            // 2. Kembalikan menjadi NOT NULL
            $table->unsignedBigInteger('actor_user_id')->nullable(false)->change();
            // 3. Pasang kembali foreign key awal (cascadeOnDelete)
            $table->foreign('actor_user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }
};
