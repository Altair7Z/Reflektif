<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'user_id',
    'title',
    'description',
    'status',
    'target_date',
])]
class ReflectionGoal extends Model
{
    protected function casts(): array
    {
        return [
            'target_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function journalEntries(): BelongsToMany
    {
        // Pivot goal_journal_entries memakai foreign key goal_id menuju reflection_goals
        return $this->belongsToMany(JournalEntry::class, 'goal_journal_entries', 'goal_id', 'journal_entry_id');
    }
}
