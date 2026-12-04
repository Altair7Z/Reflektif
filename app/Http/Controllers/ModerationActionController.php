<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreModerationActionRequest;
use App\Models\ContentReport;
use App\Models\ModerationAction;
use App\Services\ModerationActionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ModerationActionController extends Controller
{
    public function __construct(
        private readonly ModerationActionService $moderationActionService,
    ) {}

    /**
     * Menampilkan daftar log audit moderasi (read-only) sesuai lingkup peran.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ContentReport::class);

        $user = $request->user();
        $user->loadMissing('roles');

        $actions = ModerationAction::query()
            ->with([
                'actor:id,name,username',
                'targetUser:id,name,username,account_status',
                'journalEntry:id,title,moderation_status',
                'comment:id,journal_entry_id,body,moderation_status',
                'report:id,status,assigned_moderator_id',
            ])
            ->when(! $user->hasRole('admin'), function ($query) use ($user): void {
                $query->where(function ($subQuery) use ($user): void {
                    $subQuery->where('actor_user_id', $user->id)
                        ->orWhereHas('report', function ($reportQuery) use ($user): void {
                            $reportQuery->where('assigned_moderator_id', $user->id)
                                ->orWhereNull('assigned_moderator_id');
                        });
                });
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(20);

        return view('admin.audit-moderasi', [
            'actions' => $actions,
        ]);
    }

    /**
     * Mengeksekusi tindakan moderasi konten atau pengguna serta mencatat audit log atomik.
     */
    public function store(StoreModerationActionRequest $request): RedirectResponse
    {
        $action = $this->moderationActionService->execute(
            $request->user(),
            $request->validated()
        );

        if ($action->report_id !== null) {
            return redirect()->route('moderation.reports.show', $action->report_id)
                ->with('success', 'Tindakan moderasi berhasil diterapkan dan dicatat.');
        }

        if ($action->target_user_id !== null
            && $request->user()->hasRole('admin')
            && $request->input('redirect_to') === 'admin.users.show') {
            return redirect()->route('admin.users.show', $action->target_user_id)
                ->with('success', 'Tindakan moderasi berhasil diterapkan dan dicatat.');
        }

        return redirect()->route('moderation.actions.index')
            ->with('success', 'Tindakan moderasi berhasil diterapkan dan dicatat.');
    }
}
