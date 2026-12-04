<?php

namespace App\Http\Controllers;

use App\Exceptions\ExternalServiceException;
use App\Http\Requests\RequestJournalRecallSummaryRequest;
use App\Models\JournalEntry;
use App\Services\AiRecapService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class JournalRecallController extends Controller
{
    public function __construct(
        private readonly AiRecapService $aiRecapService,
    ) {}

    /**
     * Menampilkan daftar jurnal yang memenuhi syarat Journal Recall tanpa memanggil layanan AI.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $user = $request->user();

        // Membuka halaman recall tidak pernah mengirim isi jurnal ke provider AI
        $recallJournals = JournalEntry::query()
            ->where('user_id', $user->id)
            ->eligibleForRecall()
            ->with(['tags', 'reflectionPrompt'])
            ->orderBy('last_owner_opened_at')
            ->orderBy('id')
            ->paginate(10);

        return view('users.recall-jurnal', [
            'recallJournals' => $recallJournals,
            'recallNotificationsEnabled' => (bool) $user->journal_recall_notifications_enabled,
        ]);
    }

    /**
     * Membuat ringkasan AI untuk jurnal layak recall setelah menerima persetujuan eksplisit per permintaan.
     */
    public function summarize(RequestJournalRecallSummaryRequest $request, JournalEntry $journalEntry): RedirectResponse
    {
        if (! $this->aiRecapService->isJournalEligibleForRecall($journalEntry)) {
            throw ValidationException::withMessages([
                'journal' => 'Hanya jurnal published yang terlihat dan memenuhi aturan recall yang dapat diringkas.',
            ]);
        }

        try {
            $this->aiRecapService->generateRecap($journalEntry);
        } catch (ExternalServiceException $exception) {
            return back()->withErrors(['ai' => $exception->getMessage()]);
        }

        return redirect()->route('journals.show', $journalEntry)
            ->with('success', 'Ringkasan refleksi AI berhasil dibuat.');
    }
}
