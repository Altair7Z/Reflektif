<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'journal_entry_id',
    'interaction_type',
    'question',
    'response',
    'model',
    'source_journal_updated_at',
])]
class AiInteraction extends Model
{
    // Log interaksi AI bersifat append-only; hanya mencatat created_at
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'response' => 'encrypted',
            'source_journal_updated_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
