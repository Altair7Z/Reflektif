<?php

namespace App\Services;

use App\Models\AiInteraction;
use App\Models\JournalEntry;
use App\Support\JournalContent;

class AiSocraticService
{
    public function __construct(
        private readonly AiProviderService $aiProvider,
    ) {}

    public function generateSocraticReflection(JournalEntry $journalEntry, string $question): AiInteraction
    {
        $sourceJournalUpdatedAt = $journalEntry->updated_at?->copy();
        $plainContent = JournalContent::toPlainText($journalEntry->content_encrypted);

        $messages = [
            [
                'role' => 'system',
                'content' => 'Berikan pertanyaan dan panduan refleksi Socratic CBT yang empatik, non-diagnostik, dan terstruktur.',
            ],
            [
                'role' => 'user',
                'content' => "Judul jurnal: {$journalEntry->title}\nIsi jurnal:\n{$plainContent}\n\nPertanyaan pengguna:\n{$question}",
            ],
        ];

        // Panggilan jaringan AI dilakukan di luar transaksi database
        $result = $this->aiProvider->requestCompletion('socratic', $messages);

        return AiInteraction::create([
            'journal_entry_id' => $journalEntry->id,
            'interaction_type' => 'socratic',
            'question' => $question,
            'response' => $result['response'],
            'model' => $result['model'],
            'source_journal_updated_at' => $sourceJournalUpdatedAt,
        ]);
    }
}
