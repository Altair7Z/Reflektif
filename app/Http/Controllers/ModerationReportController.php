<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssignModerationReportRequest;
use App\Http\Requests\UpdateModerationReportStatusRequest;
use App\Models\ContentReport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ModerationReportController extends Controller
{
    /**
     * Menampilkan daftar laporan konten (Halaman HTML atau JSON server-side Yajra DataTables).
     */
    public function index(Request $request): View|JsonResponse
    {
        Gate::authorize('viewAny', ContentReport::class);

        $user = $request->user();
        $user->loadMissing('roles');
        $isAdmin = $user->hasRole('admin');
        $statusFilter = $request->string('status')->trim()->toString();
        $targetTypeFilter = $request->string('target_type')->trim()->toString();
        $scopeFilter = $request->string('scope')->trim()->toString();

        $query = ContentReport::query()
            ->with([
                'reporter:id,name,username',
                'assignedModerator:id,name,username',
                'journalEntry:id,title,moderation_status',
                'comment:id,journal_entry_id,body,moderation_status',
            ]);

        // Terapkan filter kepemilikan moderator di query server sebelum diserahkan ke DataTables
        if (! $isAdmin) {
            if ($scopeFilter === 'mine') {
                $query->where('assigned_moderator_id', $user->id)
                    ->whereIn('status', ['pending', 'in_review']);
            } elseif ($scopeFilter === 'available') {
                $query->whereNull('assigned_moderator_id')
                    ->whereIn('status', ['pending', 'in_review']);
            } elseif ($scopeFilter === 'done') {
                $query->where('assigned_moderator_id', $user->id)
                    ->whereIn('status', ['resolved', 'rejected']);
            } else {
                $query->where(function ($subQuery) use ($user): void {
                    $subQuery->whereNull('assigned_moderator_id')
                        ->orWhere('assigned_moderator_id', $user->id);
                });
            }
        } elseif ($scopeFilter === 'assigned') {
            $query->whereNotNull('assigned_moderator_id')
                ->whereIn('status', ['pending', 'in_review']);
        } elseif ($scopeFilter === 'done') {
            $query->whereIn('status', ['resolved', 'rejected']);
        }

        if (in_array($statusFilter, ['pending', 'in_review', 'resolved', 'rejected'], true)) {
            $query->where('status', $statusFilter);
        }

        if ($targetTypeFilter === 'journal') {
            $query->whereNotNull('journal_entry_id');
        } elseif ($targetTypeFilter === 'comment') {
            $query->whereNotNull('comment_id');
        }

        if ($request->ajax() || $request->wantsJson() || $request->has('draw')) {
            return DataTables::eloquent($query)
                ->addColumn('reporter_name', fn (ContentReport $report): string => e($report->reporter?->username ?? '-'))
                ->addColumn('moderator_name', fn (ContentReport $report): string => e($report->assignedModerator?->username ?? 'Belum ditugaskan'))
                ->addColumn('target_type', fn (ContentReport $report): string => $report->journal_entry_id !== null ? 'journal' : 'comment')
                ->addColumn('target_summary', function (ContentReport $report): string {
                    if ($report->journalEntry !== null) {
                        return e($report->journalEntry->title);
                    }

                    return e(Str::limit((string) $report->comment?->body, 80, '...'));
                })
                ->editColumn('reason', fn (ContentReport $report): string => e($report->reason))
                ->editColumn('status', fn (ContentReport $report): string => e($report->status))
                ->filterColumn('reporter_name', function ($q, $keyword): void {
                    $escaped = addcslashes((string) $keyword, '\\%_');
                    $q->whereHas('reporter', function ($subQuery) use ($escaped): void {
                        $subQuery->where('username', 'like', "%{$escaped}%")
                            ->orWhere('name', 'like', "%{$escaped}%");
                    });
                })
                ->filterColumn('moderator_name', function ($q, $keyword): void {
                    $escaped = addcslashes((string) $keyword, '\\%_');
                    $q->whereHas('assignedModerator', function ($subQuery) use ($escaped): void {
                        $subQuery->where('username', 'like', "%{$escaped}%")
                            ->orWhere('name', 'like', "%{$escaped}%");
                    });
                })
                ->only([
                    'id',
                    'status',
                    'reason',
                    'target_type',
                    'target_summary',
                    'reporter_name',
                    'moderator_name',
                    'assigned_moderator_id',
                    'created_at',
                ])
                ->escapeColumns('*')
                ->toJson();
        }

        if ($isAdmin) {
            $moderators = User::query()
                ->where('account_status', 'active')
                ->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', 'moderator'))
                ->orderBy('name')
                ->get(['id', 'name', 'username']);

            $queueCounts = [
                'pending' => ContentReport::where('status', 'pending')->count(),
                'assigned' => ContentReport::whereNotNull('assigned_moderator_id')
                    ->whereIn('status', ['pending', 'in_review'])
                    ->count(),
                'done' => ContentReport::whereIn('status', ['resolved', 'rejected'])->count(),
            ];

            $viewName = $targetTypeFilter === 'comment' ? 'admin.laporan-komentar' : 'admin.laporan';

            return view($viewName, [
                'moderators' => $moderators,
                'activeStatus' => $statusFilter,
                'activeTargetType' => $targetTypeFilter,
                'activeScope' => $scopeFilter,
                'queueCounts' => $queueCounts,
            ]);
        }

        $queueCounts = [
            'mine' => ContentReport::where('assigned_moderator_id', $user->id)
                ->whereIn('status', ['pending', 'in_review'])
                ->count(),
            'available' => ContentReport::whereNull('assigned_moderator_id')
                ->whereIn('status', ['pending', 'in_review'])
                ->count(),
            'done' => ContentReport::where('assigned_moderator_id', $user->id)
                ->whereIn('status', ['resolved', 'rejected'])
                ->count(),
        ];

        return view('admin.moderator.workspace', [
            'activeStatus' => $statusFilter,
            'activeTargetType' => $targetTypeFilter,
            'activeScope' => $scopeFilter,
            'queueCounts' => $queueCounts,
        ]);
    }

    /**
     * Menampilkan detail laporan konten beserta riwayat tindakan moderasi terkait.
     */
    public function show(Request $request, ContentReport $contentReport): View
    {
        Gate::authorize('view', $contentReport);

        $contentReport->load([
            'reporter:id,name,username,account_status',
            'assignedModerator:id,name,username',
            'journalEntry.user:id,name,username,account_status',
            'comment.user:id,name,username,account_status',
            'moderationActions.actor:id,name,username',
        ]);

        $user = $request->user();
        $user->loadMissing('roles');
        $isAdmin = $user->hasRole('admin');

        $moderators = $isAdmin
            ? User::query()
                ->where('account_status', 'active')
                ->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', 'moderator'))
                ->orderBy('name')
                ->get(['id', 'name', 'username'])
            : collect();

        $viewName = $isAdmin ? 'admin.laporan-detail' : 'admin.moderator.laporan-detail';

        return view($viewName, [
            'report' => $contentReport,
            'moderators' => $moderators,
        ]);
    }

    /**
     * Menetapkan moderator aktif pada laporan (atau klaim unassigned oleh moderator sendiri).
     */
    public function assign(AssignModerationReportRequest $request, ContentReport $contentReport): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $user->loadMissing('roles');

        DB::transaction(function () use ($contentReport, $validated, $user): void {
            $lockedReport = ContentReport::query()
                ->whereKey($contentReport->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $user->hasRole('admin') && $lockedReport->assigned_moderator_id !== null) {
                throw ValidationException::withMessages([
                    'assigned_moderator_id' => 'Laporan sudah ditugaskan ke moderator lain.',
                ]);
            }

            $lockedReport->update([
                'assigned_moderator_id' => (int) $validated['assigned_moderator_id'],
            ]);
        });

        return redirect()->route('moderation.reports.show', $contentReport)
            ->with('success', 'Penugasan moderator berhasil diperbarui.');
    }

    /**
     * Melepas penugasan moderator aktif dari laporan yang belum selesai.
     */
    public function unassign(ContentReport $contentReport): RedirectResponse
    {
        Gate::authorize('unassign', $contentReport);

        DB::transaction(function () use ($contentReport): void {
            $lockedReport = ContentReport::query()
                ->whereKey($contentReport->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedReport->update([
                'assigned_moderator_id' => null,
            ]);
        });

        return redirect()->route('moderation.reports.show', $contentReport)
            ->with('success', 'Penugasan moderator berhasil dilepas.');
    }

    /**
     * Memperbarui status laporan mengikuti alur pending -> in_review -> resolved|rejected.
     */
    public function updateStatus(UpdateModerationReportStatusRequest $request, ContentReport $contentReport): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($contentReport, $validated): void {
            $lockedReport = ContentReport::query()
                ->whereKey($contentReport->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedReport->update([
                'status' => $validated['status'],
            ]);
        });

        return redirect()->route('moderation.reports.show', $contentReport)
            ->with('success', 'Status laporan berhasil diperbarui.');
    }
}
