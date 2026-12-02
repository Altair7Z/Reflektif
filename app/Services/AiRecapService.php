<?php

namespace App\Services;

use App\Models\AiInteraction;
use App\Models\JournalEntry;
use App\Support\JournalContent;

class AiRecapService
{
    public function __construct(
        private readonly AiProviderService $aiProvider,
    ) {}

    public function isJournalEligibleForRecall(JournalEntry $journalEntry): bool
    {
        if ($journalEntry->status !== 'published' || $journalEntry->moderation_status !== 'visible') {
            return false;
        }

        if ($journalEntry->recall_pending_at !== null) {
            return true;
        }

        return $journalEntry->last_owner_opened_at !== null
            && $journalEntry->last_owner_opened_at->lessThanOrEqualTo(now()->subDays(30));
    }

    public function generateRecap(JournalEntry $journalEntry): AiInteraction
    {
        $sourceJournalUpdatedAt = $journalEntry->updated_at?->copy();
        $plainContent = JournalContent::toPlainText($journalEntry->content_encrypted);

        $messages = [
            [
                'role' => 'system',
                'content' => 'Buat ringkasan reflektif singkat dan suportif berbasis CBT dalam bahasa Indonesia berdasarkan jurnal pengguna.',
            ],
            [
                'role' => 'user',
                'content' => "Judul: {$journalEntry->title}\n\nIsi jurnal:\n{$plainContent}",
            ],
        ];

        // Panggilan jaringan AI dilakukan di luar transaksi database
        $result = $this->aiProvider->requestCompletion('journal_recap', $messages);

        return AiInteraction::create([
            'journal_entry_id' => $journalEntry->id,
            'interaction_type' => 'journal_recap',
            'question' => null,
            'response' => $result['response'],
            'model' => $result['model'],
            'source_journal_updated_at' => $sourceJournalUpdatedAt,
        ]);
    }
}
