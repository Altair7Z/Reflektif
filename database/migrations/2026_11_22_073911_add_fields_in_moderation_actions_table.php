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
            // Menambahkan target langsung ke jurnal atau komentar
            $table->foreignId('journal_entry_id')
                ->nullable()
                ->after('target_user_id')
                ->constrained('journal_entries')
                ->nullOnDelete();
            $table->foreignId('comment_id')
                ->nullable()
                ->after('journal_entry_id')
                ->constrained('comments')
                ->nullOnDelete();
        });
    }
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('moderation_actions', function (Blueprint $table) {
            // Melepas foreign key terlebih dahulu sebelum menghapus kolom
            $table->dropForeign(['journal_entry_id']);
            $table->dropForeign(['comment_id']);
            // Menghapus kolom fisik dari tabel
            $table->dropColumn(['journal_entry_id', 'comment_id']);
        });
    }
};
