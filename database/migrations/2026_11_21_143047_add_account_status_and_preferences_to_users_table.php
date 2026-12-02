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
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_status', 20)->default('active')->after('bio');
            $table->timestamp('suspended_until')->nullable()->after('account_status');
            $table->boolean('journal_recall_notifications_enabled')->default(true)->after('suspended_until');
        });
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'account_status',
                'suspended_until',
                'journal_recall_notifications_enabled',
            ]);
        });
    }
};
