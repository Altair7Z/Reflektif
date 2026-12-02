<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\ModerationAction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    /**
     * Menampilkan ringkasan metrik dan agregat laporan yang didukung skema untuk halaman admin.
     */
    public function index(Request $request): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        $reportStatusCounts = ContentReport::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $reportStatuses = ['pending', 'in_review', 'resolved', 'rejected'];

        $stats = [
            'total_users' => User::count(),
            'pending_reports' => (int) ($reportStatusCounts['pending'] ?? 0),
            'in_review_reports' => (int) ($reportStatusCounts['in_review'] ?? 0),
            'total_journals' => JournalEntry::count(),
            'hidden_journals' => JournalEntry::where('moderation_status', 'hidden')->count(),
            'hidden_comments' => Comment::where('moderation_status', 'hidden')->count(),
        ];

        $userStatusCounts = User::query()
            ->selectRaw('account_status, COUNT(*) as total')
            ->groupBy('account_status')
            ->pluck('total', 'account_status');

        $extraStats = [
            'active_users' => (int) ($userStatusCounts['active'] ?? 0),
            'restricted_users' => (int) ($userStatusCounts['restricted'] ?? 0),
            'suspended_users' => (int) ($userStatusCounts['suspended'] ?? 0),
            'total_comments' => Comment::count(),
            'actions_today' => ModerationAction::where('created_at', '>=', now()->startOfDay())->count(),
        ];

        $reportStatusChart = [
            'labels' => ['Pending', 'In Review', 'Resolved', 'Rejected'],
            'series' => array_map(
                fn (string $status): int => (int) ($reportStatusCounts[$status] ?? 0),
                $reportStatuses
            ),
        ];

        // Grafik 7 hari terakhir untuk laporan diselesaikan
        $resolvedStart = now()->subDays(6)->startOfDay();
        $resolvedRows = ContentReport::query()
            ->where('status', 'resolved')
            ->where('updated_at', '>=', $resolvedStart)
            ->get(['id', 'updated_at']);

        $resolvedLabels = [];
        $resolvedSeries = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $day = now()->subDays($offset);
            $resolvedLabels[] = $day->translatedFormat('d M');
            $resolvedSeries[] = $resolvedRows->filter(
                fn (ContentReport $r): bool => $r->updated_at?->isSameDay($day) ?? false
            )->count();
        }

        $resolvedChart = [
            'labels' => $resolvedLabels,
            'series' => $resolvedSeries,
            'total' => array_sum($resolvedSeries),
        ];

        $recentActions = ModerationAction::query()
            ->with(['actor:id,name', 'targetUser:id,name', 'report:id'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get();

        return view('admin.dashboard', compact(
            'stats',
            'extraStats',
            'reportStatusChart',
            'resolvedChart',
            'recentActions',
        ));
    }
}
