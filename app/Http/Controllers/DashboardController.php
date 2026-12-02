<?php

namespace App\Http\Controllers;

use App\Models\Agenda;
use App\Models\JournalEntry;
use App\Models\ReflectionGoal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Menampilkan dashboard utama member beserta daftar jurnal yang memenuhi syarat Journal Recall.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $userId = $user->id;

        $activeFilter = $request->string('filter')->trim()->toString();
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

        $searchTerm = trim($request->string('q')->toString());

        // Filter dan pencarian hanya memengaruhi jurnal milik pengguna aktif.
        // Membuka daftar tidak memperbarui last_owner_opened_at.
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

        // Recall ditampilkan bila preferensi aktif.
        // Kepemilikan (user_id), status publikasi ('published'), dan moderasi ('visible') wajib dipenuhi
        // agar recall_pending_at tidak pernah meloloskan draft, arsip, atau konten tersembunyi.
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

        $recentJournals = $journals->take(2);

        $activeGoals = ReflectionGoal::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->orderByRaw('CASE WHEN target_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('target_date')
            ->orderByDesc('created_at')
            ->take(5)
            ->get();

        $agendaSummary = Agenda::summaryForUser($user);
        $hasGoogleConnection = $agendaSummary['hasGoogleConnection'];
        $dailyAgendas = $agendaSummary['dailyAgendas'];
        $weeklyAgendas = $agendaSummary['weeklyAgendas'];

        $weekStart = now()->startOfWeek(Carbon::MONDAY);
        $weekEnd = now()->endOfWeek(Carbon::SUNDAY);

        $weeklyEntries = JournalEntry::query()
            ->select(['id', 'energy_score', 'created_at'])
            ->where('user_id', $userId)
            ->whereBetween('created_at', [$weekStart, $weekEnd])
            ->get();

        $dayInitials = ['S', 'S', 'R', 'K', 'J', 'S', 'M'];
        $weeklyDays = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $hasEntry = $weeklyEntries->contains(
                fn (JournalEntry $entry): bool => $entry->created_at?->isSameDay($day) ?? false
            );
            $weeklyDays[] = [
                'label' => $dayInitials[$i],
                'date' => $day->toDateString(),
                'is_today' => $day->isToday(),
                'has_entry' => $hasEntry,
            ];
        }

        $scoredWeekly = $weeklyEntries->whereNotNull('energy_score');
        $weeklyEnergyAvg = $scoredWeekly->isNotEmpty()
            ? round((float) $scoredWeekly->avg('energy_score'), 1)
            : null;

        return view('users.beranda', compact(
            'journals',
            'recentJournals',
            'recallEligibleJournals',
            'stats',
            'recallNotificationsEnabled',
            'activeGoals',
            'dailyAgendas',
            'weeklyAgendas',
            'hasGoogleConnection',
            'weeklyDays',
            'weeklyEnergyAvg',
            'filters',
            'activeFilter',
            'searchTerm',
        ));
    }
}
