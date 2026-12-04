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

        $journalListing = JournalEntry::memberListingData(
            $user,
            $request->string('filter')->trim()->toString(),
            trim($request->string('q')->toString()),
        );
        $recentJournals = $journalListing['journals']->take(2);

        $activeGoals = ReflectionGoal::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->orderByRaw('CASE WHEN target_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('target_date')
            ->orderByDesc('created_at')
            ->take(5)
            ->get();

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

        return view('users.beranda', array_merge(
            $journalListing,
            Agenda::summaryForUser($user),
            compact('recentJournals', 'activeGoals', 'weeklyDays', 'weeklyEnergyAvg'),
        ));
    }
}
