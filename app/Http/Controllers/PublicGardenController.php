<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\ReflectionPrompt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PublicGardenController extends Controller
{
    /**
     * Halaman beranda umum untuk tamu dan pengunjung awal.
     */
    public function home(): View
    {
        $recentJournals = Schema::hasTable('journal_entries')
            ? JournalEntry::query()
                ->with(['user:id,name,username,avatar,bio', 'tags:id,name'])
                ->where('status', 'published')
                ->where('moderation_status', 'visible')
                ->where('visibility', 'public')
                ->whereHas('user', fn ($query) => $query->whereIn('account_status', ['active', 'restricted']))
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->limit(3)
                ->get()
            : collect();

        return view('home', [
            'recentJournals' => $recentJournals,
        ]);
    }

    /**
     * Daftar jurnal publik & komunitas di Public Garden.
     */
    public function index(Request $request): View
    {
        $visibleVisibilities = $request->user() !== null
            ? ['public', 'community']
            : ['public'];

        $search = trim((string) $request->query('q', ''));
        $activeTopic = trim((string) $request->query('topik', ''));
        $activeTag = trim((string) $request->query('tag', ''));

        $query = JournalEntry::query()
            ->with(['user:id,name,username,avatar,bio', 'tags:id,name', 'reflectionPrompt:id,title,topic'])
            ->where('status', 'published')
            ->where('moderation_status', 'visible')
            ->whereIn('visibility', $visibleVisibilities)
            ->whereHas('user', fn ($userQuery) => $userQuery->whereIn('account_status', ['active', 'restricted']));

        if ($activeTopic !== '') {
            $query->whereHas('reflectionPrompt', function ($promptQuery) use ($activeTopic): void {
                $promptQuery->where('topic', $activeTopic);
            });
        }

        if ($activeTag !== '') {
            $query->whereHas('tags', function ($tagQuery) use ($activeTag): void {
                $tagQuery->where('name', $activeTag);
            });
        }

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $pattern = '%'.$escaped.'%';

            $query->where(function ($subQuery) use ($pattern): void {
                $subQuery->where('title', 'like', $pattern)
                    ->orWhereHas('user', function ($userQuery) use ($pattern): void {
                        $userQuery->where('name', 'like', $pattern)
                            ->orWhere('username', 'like', $pattern);
                    })
                    ->orWhereHas('tags', function ($tagQuery) use ($pattern): void {
                        $tagQuery->where('name', 'like', $pattern);
                    });
            });
        }

        $journals = $query
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->paginate(6)
            ->withQueryString();

        $topics = ReflectionPrompt::query()
            ->where('is_active', true)
            ->whereNotNull('topic')
            ->where('topic', '!=', '')
            ->distinct()
            ->orderBy('topic')
            ->pluck('topic');

        return view('publicGarden', [
            'journals' => $journals,
            'topics' => $topics,
            'activeTopic' => $activeTopic,
            'activeTag' => $activeTag,
            'search' => $search,
        ]);
    }

    /**
     * Detail jurnal Public Garden (tamu hanya untuk public; member untuk public/community).
     */
    public function show(Request $request, JournalEntry $journalEntry): View
    {
        $visibleVisibilities = $request->user() !== null
            ? ['public', 'community']
            : ['public'];

        $journalEntry->loadMissing('user:id,name,username,avatar,bio,account_status');

        if (
            $journalEntry->status !== 'published'
            || $journalEntry->moderation_status !== 'visible'
            || ! in_array($journalEntry->visibility, $visibleVisibilities, true)
            || ! in_array($journalEntry->user?->account_status, ['active', 'restricted'], true)
        ) {
            abort(404);
        }

        $journalEntry->load([
            'tags:id,name',
            'reflectionPrompt:id,title,topic',
            'comments' => function ($query): void {
                $query->where('moderation_status', 'visible')
                    ->whereHas('user', fn ($userQuery) => $userQuery->whereIn('account_status', ['active', 'restricted']))
                    ->with('user:id,name,username,avatar')
                    ->orderBy('created_at');
            },
        ]);

        return view('detail-jurnal', [
            'journalEntry' => $journalEntry,
            'author' => $journalEntry->user,
            'comments' => $journalEntry->comments,
        ]);
    }

    /**
     * Profil publik penulis beserta daftar jurnal terbitnya yang layak tayang.
     */
    public function author(Request $request, ?string $username = null): View
    {
        $visibleVisibilities = $request->user() !== null
            ? ['public', 'community']
            : ['public'];

        $requestedUsername = $username !== null && $username !== ''
            ? $username
            : trim((string) $request->query('user', ''));

        $author = null;

        if ($requestedUsername !== '') {
            $author = User::query()
                ->select(['id', 'name', 'username', 'avatar', 'bio'])
                ->where('username', $requestedUsername)
                ->whereIn('account_status', ['active', 'restricted'])
                ->firstOrFail();
        } else {
            $latestPublic = JournalEntry::query()
                ->select(['id', 'user_id'])
                ->where('status', 'published')
                ->where('moderation_status', 'visible')
                ->whereIn('visibility', $visibleVisibilities)
                ->whereHas('user', fn ($query) => $query->whereIn('account_status', ['active', 'restricted']))
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->first();

            if ($latestPublic !== null) {
                $author = User::query()
                    ->select(['id', 'name', 'username', 'avatar', 'bio'])
                    ->whereIn('account_status', ['active', 'restricted'])
                    ->find($latestPublic->user_id);
            }
        }

        $journals = collect();
        $publicJournalCount = 0;

        if ($author !== null) {
            $baseQuery = JournalEntry::query()
                ->where('user_id', $author->id)
                ->where('status', 'published')
                ->where('moderation_status', 'visible')
                ->whereIn('visibility', $visibleVisibilities);

            $publicJournalCount = (clone $baseQuery)->count();

            $journals = $baseQuery
                ->with(['user:id,name,username,avatar', 'tags:id,name'])
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->limit(12)
                ->get();
        }

        return view('profil-penulis', [
            'author' => $author,
            'journals' => $journals,
            'publicJournalCount' => $publicJournalCount,
        ]);
    }
}
