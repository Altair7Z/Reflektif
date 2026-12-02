<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJournalEntryRequest;
use App\Http\Requests\UpdateJournalEntryRequest;
use App\Http\Requests\UpdateJournalVisibilityRequest;
use App\Models\Agenda;
use App\Models\JournalEntry;
use App\Models\ReflectionGoal;
use App\Models\ReflectionPrompt;
use App\Models\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class JournalEntryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $user = $request->user();
        $userId = $user->id;

        $filters = [
            'all' => 'Semua',
            'draft' => 'Draft',
            'private' => 'Private',
            'community' => 'Community',
            'public' => 'Public',
        ];

        $activeFilter = $request->string('filter')->trim()->toString();
        if (! array_key_exists($activeFilter, $filters)) {
            $activeFilter = 'all';
        }

        $searchTerm = trim($request->string('q')->toString());

        // Membuka daftar tidak memperbarui last_owner_opened_at
        $journalsQuery = JournalEntry::query()->where('user_id', $userId);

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

        $recallEligibleJournals = $recallNotificationsEnabled
            ? JournalEntry::query()
                ->where('user_id', $userId)
                ->eligibleForRecall()
                ->with(['tags'])
                ->orderBy('last_owner_opened_at')
                ->orderBy('id')
                ->take(5)
                ->get()
            : collect();

        $stats = [
            'total_journals' => JournalEntry::where('user_id', $userId)->count(),
            'journals_this_month' => JournalEntry::where('user_id', $userId)
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
            'active_goals' => ReflectionGoal::where('user_id', $userId)
                ->where('status', 'active')
                ->count(),
        ];

        return view('users.catatan', compact(
            'journals',
            'recallEligibleJournals',
            'stats',
            'recallNotificationsEnabled',
            'filters',
            'activeFilter',
            'searchTerm',
        ));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', JournalEntry::class);

        $prompts = ReflectionPrompt::query()->active()->orderBy('title')->get();
        $tags = Tag::query()->active()->orderBy('name')->get();
        $goals = ReflectionGoal::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('status')
            ->orderBy('title')
            ->get();

        return view('users.editor-jurnal', array_merge(
            compact('prompts', 'tags', 'goals'),
            Agenda::summaryForUser($request->user())
        ));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreJournalEntryRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $journalEntry = DB::transaction(function () use ($request, $validated): JournalEntry {
            $entry = new JournalEntry([
                'reflection_prompt_id' => $validated['reflection_prompt_id'] ?? null,
                'title' => $validated['title'],
                'content_encrypted' => $validated['content'],
                'status' => $validated['status'],
                'visibility' => $validated['visibility'],
                'energy_score' => $validated['energy_score'] ?? null,
            ]);
            $entry->forceFill([
                'user_id' => $request->user()->id,
                'published_at' => $validated['status'] === 'published' ? now() : null,
                'last_owner_opened_at' => now(),
                'moderation_status' => 'visible',
            ])->save();

            $this->syncResolvedTags($entry, $validated, false);

            if (! empty($validated['goals'])) {
                $entry->goals()->sync(array_values(array_unique($validated['goals'])));
            }

            return $entry;
        });

        return redirect()
            ->route('journals.show', $journalEntry)
            ->with('success', 'Jurnal berhasil disimpan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, JournalEntry $journalEntry): View
    {
        Gate::authorize('view', $journalEntry);

        $isOwner = $request->user()->id === $journalEntry->user_id;

        if ($isOwner) {
            // Periksa kelayakan recall SEBELUM memperbarui last_owner_opened_at agar ambang 30 hari tidak terhapus
            $isEligibleForRecall = $journalEntry->status === 'published'
                && $journalEntry->moderation_status === 'visible'
                && $journalEntry->last_owner_opened_at !== null
                && $journalEntry->last_owner_opened_at->lte(now()->subDays(30));

            $updates = ['last_owner_opened_at' => now()];

            if ($isEligibleForRecall && $journalEntry->recall_pending_at === null) {
                $updates['recall_pending_at'] = now();
            }

            $journalEntry->forceFill($updates)->save();
        }

        $relations = [
            'user:id,name,username,avatar',
            'reflectionPrompt',
            'tags',
            'comments' => fn ($query) => $query->visible()->with('user:id,name,username,avatar')->latest(),
        ];

        if ($isOwner) {
            $relations[] = 'followups';
            $relations[] = 'aiInteractions';
        }

        $journalEntry->load($relations);

        return view('users.detail-jurnal', compact('journalEntry', 'isOwner'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, JournalEntry $journalEntry): View
    {
        Gate::authorize('update', $journalEntry);

        $journalEntry->load(['tags', 'reflectionPrompt', 'goals']);
        $existingTagIds = $journalEntry->tags->pluck('id')->all();

        $prompts = ReflectionPrompt::query()
            ->where('is_active', true)
            ->when($journalEntry->reflection_prompt_id, function ($query, int $promptId): void {
                $query->orWhere('id', $promptId);
            })
            ->orderBy('title')
            ->get();

        // Tag nonaktif yang sudah terpasang pada jurnal lama tetap dimuat agar tidak hilang saat edit
        $tags = Tag::query()
            ->where('is_active', true)
            ->when($existingTagIds !== [], function ($query) use ($existingTagIds): void {
                $query->orWhereIn('id', $existingTagIds);
            })
            ->orderBy('name')
            ->get();

        $goals = ReflectionGoal::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('status')
            ->orderBy('title')
            ->get();

        return view('users.editor-jurnal', array_merge(
            compact('journalEntry', 'prompts', 'tags', 'goals'),
            Agenda::summaryForUser($request->user())
        ));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateJournalEntryRequest $request, JournalEntry $journalEntry): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($journalEntry, $validated): void {
            $attributes = [];

            // Hanya ubah field yang memang dikirim agar prompt, tag, atau field opsional lain pada PUT/PATCH tidak terhapus tanpa sengaja
            if (array_key_exists('reflection_prompt_id', $validated)) {
                $attributes['reflection_prompt_id'] = $validated['reflection_prompt_id'];
            }

            if (array_key_exists('title', $validated)) {
                $attributes['title'] = $validated['title'];
            }

            if (array_key_exists('content', $validated)) {
                $attributes['content_encrypted'] = $validated['content'];
            }

            $serverAttributes = [];

            if (array_key_exists('status', $validated)) {
                $attributes['status'] = $validated['status'];

                if ($validated['status'] === 'published' && $journalEntry->published_at === null) {
                    $serverAttributes['published_at'] = now();
                }
            }

            if (array_key_exists('visibility', $validated)) {
                $attributes['visibility'] = $validated['visibility'];
            }

            if (array_key_exists('energy_score', $validated)) {
                $attributes['energy_score'] = $validated['energy_score'];
            }

            if ($attributes !== [] || $serverAttributes !== []) {
                $journalEntry->fill($attributes);
                $journalEntry->forceFill($serverAttributes);
                $journalEntry->save();
            }

            $shouldSyncTags = array_key_exists('tags', $validated)
                || array_key_exists('tag_names', $validated)
                || ! empty($validated['sync_tags']);

            $this->syncResolvedTags($journalEntry, $validated, $shouldSyncTags);

            if (array_key_exists('goals', $validated) || ! empty($validated['sync_goals'])) {
                $journalEntry->goals()->sync(array_values(array_unique($validated['goals'] ?? [])));
            }
        });

        return redirect()
            ->route('journals.show', $journalEntry)
            ->with('success', 'Jurnal berhasil diperbarui.');
    }

    /**
     * Mengumpulkan ID tag dari pilihan aktif maupun penulisan tag manual oleh pengguna.
     *
     * @param  array<string, mixed>  $validated
     */
    private function syncResolvedTags(JournalEntry $entry, array $validated, bool $allowEmptySync): void
    {
        $hasTagsInput = array_key_exists('tags', $validated) || array_key_exists('tag_names', $validated);
        if (! $allowEmptySync && ! $hasTagsInput) {
            return;
        }

        $tagIds = array_map('intval', $validated['tags'] ?? []);
        $tagNames = $validated['tag_names'] ?? [];

        if (is_array($tagNames) && $tagNames !== []) {
            $existingAttachedIds = $entry->exists
                ? $entry->tags()->pluck('tags.id')->map(fn ($id): int => (int) $id)->all()
                : [];

            foreach ($tagNames as $rawName) {
                $name = trim((string) $rawName);
                if ($name === '') {
                    continue;
                }

                $normalizedName = Str::lower($name);
                $tag = Tag::query()
                    ->whereRaw('LOWER(name) = ?', [$normalizedName])
                    ->first();

                if ($tag === null) {
                    try {
                        $tag = Tag::create([
                            'name' => $normalizedName,
                            'is_active' => true,
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        $tag = Tag::query()
                            ->whereRaw('LOWER(name) = ?', [$normalizedName])
                            ->firstOrFail();
                    }
                }

                if ($tag->is_active || in_array((int) $tag->id, $existingAttachedIds, true)) {
                    $tagIds[] = (int) $tag->id;
                }
            }
        }

        $uniqueTagIds = array_values(array_unique($tagIds));
        if ($allowEmptySync || $uniqueTagIds !== []) {
            $entry->tags()->sync($uniqueTagIds);
        }
    }

    /**
     * Mengarsipkan jurnal milik pengguna (pengganti hard delete).
     */
    public function archive(JournalEntry $journalEntry): RedirectResponse
    {
        Gate::authorize('archive', $journalEntry);

        $journalEntry->update(['status' => 'archived']);

        return redirect()
            ->route('dashboard')
            ->with('success', 'Jurnal berhasil diarsipkan.');
    }

    /**
     * Mengatur visibilitas jurnal milik pengguna.
     */
    public function updateVisibility(UpdateJournalVisibilityRequest $request, JournalEntry $journalEntry): RedirectResponse
    {
        $validated = $request->validated();

        $journalEntry->update([
            'visibility' => $validated['visibility'],
        ]);

        return redirect()
            ->route('journals.show', $journalEntry)
            ->with('success', 'Visibilitas jurnal berhasil diperbarui.');
    }
}
