<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReflectionPromptRequest;
use App\Http\Requests\UpdateReflectionPromptRequest;
use App\Models\ReflectionPrompt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminReflectionPromptController extends Controller
{
    /**
     * Menampilkan daftar master prompt refleksi beserta jumlah jurnal yang menggunakannya.
     */
    public function index(Request $request): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        $statusFilter = $request->string('status')->trim()->toString();
        $topicFilter = $request->string('topic')->trim()->toString();
        $searchTerm = trim($request->string('q')->toString());

        $prompts = ReflectionPrompt::query()
            ->withCount('journalEntries')
            ->when($statusFilter === 'active', fn ($query) => $query->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($topicFilter !== '', fn ($query) => $query->where('topic', $topicFilter))
            ->when($searchTerm !== '', function ($query) use ($searchTerm): void {
                $pattern = '%'.addcslashes($searchTerm, '\\%_').'%';
                $query->where(function ($subQuery) use ($pattern): void {
                    $subQuery->where('title', 'like', $pattern)
                        ->orWhere('topic', 'like', $pattern)
                        ->orWhere('question', 'like', $pattern);
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $promptCounts = [
            'total' => ReflectionPrompt::count(),
            'active' => ReflectionPrompt::where('is_active', true)->count(),
            'inactive' => ReflectionPrompt::where('is_active', false)->count(),
        ];

        return view('admin.prompt', [
            'prompts' => $prompts,
            'activeStatus' => $statusFilter,
            'activeTopic' => $topicFilter,
            'searchTerm' => $searchTerm,
            'promptCounts' => $promptCounts,
        ]);
    }

    /**
     * Menampilkan formulir pembuatan prompt refleksi baru.
     */
    public function create(Request $request): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        return view('admin.prompt-baru');
    }

    /**
     * Menyimpan prompt refleksi baru dengan status aktif default bila tidak dikirim.
     */
    public function store(StoreReflectionPromptRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        ReflectionPrompt::create([
            'title' => $validated['title'],
            'question' => $validated['question'],
            'topic' => $validated['topic'],
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return redirect()->route('admin.prompts.index')
            ->with('success', 'Prompt refleksi berhasil ditambahkan.');
    }

    /**
     * Menampilkan formulir penyuntingan prompt refleksi.
     */
    public function edit(Request $request, ReflectionPrompt $reflectionPrompt): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        return view('admin.prompt-edit', [
            'prompt' => $reflectionPrompt,
        ]);
    }

    /**
     * Memperbarui data prompt refleksi tanpa mengganggu jurnal lama yang sudah tertaut.
     */
    public function update(UpdateReflectionPromptRequest $request, ReflectionPrompt $reflectionPrompt): RedirectResponse
    {
        $validated = $request->validated();

        if (array_key_exists('is_active', $validated)) {
            $validated['is_active'] = (bool) $validated['is_active'];
        }

        if ($validated !== []) {
            $reflectionPrompt->update($validated);
        }

        return redirect()->route('admin.prompts.index')
            ->with('success', 'Prompt refleksi berhasil diperbarui.');
    }

    /**
     * Menonaktifkan prompt refleksi melalui flag is_active tanpa hard delete.
     */
    public function deactivate(Request $request, ReflectionPrompt $reflectionPrompt): RedirectResponse
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        $reflectionPrompt->update([
            'is_active' => false,
        ]);

        return redirect()->route('admin.prompts.index')
            ->with('success', 'Prompt refleksi berhasil dinonaktifkan.');
    }

    /**
     * Menghapus prompt nonaktif yang belum pernah dipakai jurnal mana pun.
     */
    public function purge(Request $request, ReflectionPrompt $reflectionPrompt): RedirectResponse
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        if ($reflectionPrompt->is_active || $reflectionPrompt->journalEntries()->exists()) {
            return redirect()->route('admin.prompts.index')
                ->withErrors(['prompt' => 'Hanya prompt nonaktif yang belum dipakai jurnal yang dapat dihapus.']);
        }

        $reflectionPrompt->delete();

        return redirect()->route('admin.prompts.index')
            ->with('success', 'Prompt nonaktif yang belum terpakai berhasil dihapus.');
    }
}
