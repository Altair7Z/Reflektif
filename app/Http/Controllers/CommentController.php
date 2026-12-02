<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Http\Requests\UpdateCommentRequest;
use App\Models\Comment;
use App\Models\JournalEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    /**
     * Menyimpan komentar baru pada jurnal yang diizinkan.
     */
    public function store(StoreCommentRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $journalEntry = JournalEntry::query()->findOrFail($validated['journal_entry_id']);
        Gate::authorize('create', [Comment::class, $journalEntry]);

        $comment = new Comment([
            'journal_entry_id' => $journalEntry->id,
            'body' => $validated['body'],
        ]);
        // Identitas penulis dan status moderasi awal ditetapkan oleh server
        $comment->forceFill([
            'user_id' => $request->user()->id,
            'moderation_status' => 'visible',
        ])->save();

        return redirect()
            ->route('journals.show', $journalEntry)
            ->with('success', 'Komentar berhasil dikirim.');
    }

    /**
     * Memperbarui isi komentar milik pengguna.
     */
    public function update(UpdateCommentRequest $request, Comment $comment): RedirectResponse
    {
        Gate::authorize('update', $comment);

        $validated = $request->validated();

        $comment->update([
            'body' => $validated['body'],
        ]);

        return redirect()
            ->route('journals.show', $comment->journal_entry_id)
            ->with('success', 'Komentar berhasil diperbarui.');
    }
}
