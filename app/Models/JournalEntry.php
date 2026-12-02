<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Hanya field konten yang diisi penulis; kepemilikan, timestamp sistem, dan moderation_status dikelola server
#[Fillable([
    'reflection_prompt_id',
    'title',
    'content_encrypted',
    'status',
    'visibility',
    'energy_score',
])]
class JournalEntry extends Model
{
    protected function casts(): array
    {
        return [
            'content_encrypted' => 'encrypted',
            'energy_score' => 'integer',
            'published_at' => 'datetime',
            'last_owner_opened_at' => 'datetime',
            'recall_pending_at' => 'datetime',
        ];
    }

    // Relasi Domain Jurnal
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reflectionPrompt(): BelongsTo
    {
        return $this->belongsTo(ReflectionPrompt::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function tags(): BelongsToMany
    {
        // Eksplisit menunjuk ke tabel pivot journal_entry_tags
        return $this->belongsToMany(Tag::class, 'journal_entry_tags');
    }

    public function aiInteractions(): HasMany
    {
        return $this->hasMany(AiInteraction::class);
    }

    public function followups(): HasMany
    {
        return $this->hasMany(JournalFollowup::class);
    }

    public function goals(): BelongsToMany
    {
        return $this->belongsToMany(ReflectionGoal::class, 'goal_journal_entries', 'journal_entry_id', 'goal_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ContentReport::class);
    }

    public function moderationActions(): HasMany
    {
        return $this->hasMany(ModerationAction::class);
    }

    // Scopes
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('moderation_status', 'visible');
    }

    public function scopeEligibleForRecall(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where('moderation_status', 'visible')
            ->where(function (Builder $subQuery): void {
                $subQuery->whereNotNull('recall_pending_at')
                    ->orWhere(function (Builder $ageQuery): void {
                        $ageQuery->whereNotNull('last_owner_opened_at')
                            ->where('last_owner_opened_at', '<=', now()->subDays(30));
                    });
            });
    }
}
