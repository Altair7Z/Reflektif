<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContentReportRequest;
use App\Models\ContentReport;
use Illuminate\Http\RedirectResponse;

class ContentReportController extends Controller
{
    /**
     * Menyimpan laporan konten komunitas dari member active atau restricted dengan status pending.
     */
    public function store(StoreContentReportRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // Identitas pelapor, status awal, dan penugasan selalu ditetapkan oleh server
        ContentReport::create([
            'reporter_id' => $request->user()->id,
            'journal_entry_id' => $validated['journal_entry_id'] ?? null,
            'comment_id' => $validated['comment_id'] ?? null,
            'reason' => $validated['reason'],
            'description' => $validated['description'] ?? null,
            'status' => 'pending',
            'assigned_moderator_id' => null,
        ]);

        return back()
            ->with('success', 'Laporan konten berhasil dikirim dan akan ditinjau moderator.')
            ->with('report_submitted', true);
    }
}
