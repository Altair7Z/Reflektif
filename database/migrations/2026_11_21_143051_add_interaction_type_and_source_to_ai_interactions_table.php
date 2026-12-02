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
        Schema::table('ai_interactions', function (Blueprint $table) {
            $table->string('interaction_type', 30)->default('socratic')->after('journal_entry_id');
            $table->timestamp('source_journal_updated_at')->nullable()->after('model');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_interactions', function (Blueprint $table) {
            $table->dropColumn([
                'interaction_type',
                'source_journal_updated_at',
            ]);
        });
    }
};
