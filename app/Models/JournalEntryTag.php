<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('journal_entry_tags')]
#[WithoutTimestamps]
#[Fillable(['journal_entry_id', 'tag_id'])]
class JournalEntryTag extends Model
{
    // Relasi balik ke Jurnal
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    // Relasi balik ke Tag
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }
}
