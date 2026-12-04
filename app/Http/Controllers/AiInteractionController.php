<?php

namespace App\Http\Controllers;

use App\Exceptions\ExternalServiceException;
use App\Http\Requests\StoreAiSocraticRequest;
use App\Models\JournalEntry;
use App\Services\AiSocraticService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AiInteractionController extends Controller
{
    public function __construct(
        private readonly AiSocraticService $aiSocraticService,
    ) {}

    /**
     * Menampilkan riwayat interaksi AI terenkripsi khusus untuk pemilik jurnal.
     */
    public function index(Request $request, JournalEntry $journalEntry): View
    {
        Gate::authorize('view', $journalEntry);
        abort_if($journalEntry->user_id !== $request->user()->id, 403);

        $interactions = $journalEntry->aiInteractions()
            ->latest('created_at')
            ->latest('id')
            ->get();

        return view('users.riwayat-ai', [
            'journalEntry' => $journalEntry,
            'interactions' => $interactions,
        ]);
    }

    /**
     * Menghasilkan panduan refleksi Socratic AI baru berdasarkan pertanyaan pemilik jurnal.
     */
    public function store(StoreAiSocraticRequest $request, JournalEntry $journalEntry): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->aiSocraticService->generateSocraticReflection($journalEntry, $validated['question']);
        } catch (ExternalServiceException $exception) {
            return back()
                ->withErrors(['ai' => $exception->getMessage()])
                ->withInput($request->only('question'));
        }

        return redirect()->route('journals.show', $journalEntry)
            ->with('success', 'Interaksi Socratic AI berhasil ditambahkan.');
    }
}
