<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJournalFollowupRequest;
use App\Models\JournalEntry;
use Illuminate\Http\RedirectResponse;

class JournalFollowupController extends Controller
{
    /**
     * Menambahkan catatan tindak lanjut refleksi khusus pada jurnal milik pengguna.
     */
    public function store(StoreJournalFollowupRequest $request, JournalEntry $journalEntry): RedirectResponse
    {
        $validated = $request->validated();

        $journalEntry->followups()->create([
            'body' => $validated['body'],
            'energy_score' => $validated['energy_score'] ?? null,
        ]);

        return redirect()->route('journals.show', $journalEntry)
            ->with('success', 'Tindak lanjut jurnal berhasil ditambahkan.');
    }
}
