<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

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

    /**
     * Memuat daftar jurnal milik pengguna beserta filter, kandidat recall, dan statistik ringkas.
     *
     * @return array{
     *     journals: LengthAwarePaginator<int, JournalEntry>,
     *     recallEligibleJournals: Collection<int, JournalEntry>,
     *     stats: array{total_journals: int, journals_this_month: int, active_goals: int},
     *     recallNotificationsEnabled: bool,
     *     filters: array<string, string>,
     *     activeFilter: string,
     *     searchTerm: string,
     * }
     */
    public static function memberListingData(User $user, string $activeFilter = 'all', string $searchTerm = ''): array
    {
        $filters = [
            'all' => 'Semua',
            'draft' => 'Draft',
            'private' => 'Private',
            'community' => 'Community',
            'public' => 'Public',
        ];

        if (! array_key_exists($activeFilter, $filters)) {
            $activeFilter = 'all';
        }

        // Membuka daftar tidak memperbarui last_owner_opened_at
        $journalsQuery = static::query()->where('user_id', $user->id);

        if ($activeFilter === 'draft') {
            $journalsQuery->where('status', 'draft');
        } elseif ($activeFilter !== 'all') {
            $journalsQuery->where('visibility', $activeFilter);
        }

        if ($searchTerm !== '') {
            $journalsQuery->where('title', 'like', '%'.addcslashes($searchTerm, '\\%_').'%');
        }

        $journals = $journalsQuery
            ->with(['tags', 'reflectionPrompt'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $recallNotificationsEnabled = (bool) $user->journal_recall_notifications_enabled;

        // Kepemilikan (user_id), status publikasi ('published'), dan moderasi ('visible') ditegakkan scope
        $recallEligibleJournals = $recallNotificationsEnabled
            ? static::query()
                ->where('user_id', $user->id)
                ->eligibleForRecall()
                ->with(['tags'])
                ->orderBy('last_owner_opened_at')
                ->orderBy('id')
                ->take(5)
                ->get()
            : collect();

        $stats = [
            'total_journals' => static::where('user_id', $user->id)->count(),
            'journals_this_month' => static::where('user_id', $user->id)
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
            'active_goals' => ReflectionGoal::where('user_id', $user->id)
                ->where('status', 'active')
                ->count(),
        ];

        return compact(
            'journals',
            'recallEligibleJournals',
            'stats',
            'recallNotificationsEnabled',
            'filters',
            'activeFilter',
            'searchTerm',
        );
    }
}
