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
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreignId('reflection_prompt_id')->nullable()->after('user_id')->constrained('reflection_prompts')->nullOnDelete();
            $table->timestamp('last_owner_opened_at')->nullable()->after('energy_score');
            $table->timestamp('recall_pending_at')->nullable()->after('last_owner_opened_at');
            $table->string('moderation_status', 20)->default('visible')->after('recall_pending_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropForeign(['reflection_prompt_id']);
            $table->dropColumn([
                'reflection_prompt_id',
                'last_owner_opened_at',
                'recall_pending_at',
                'moderation_status',
            ]);
        });
    }
};
