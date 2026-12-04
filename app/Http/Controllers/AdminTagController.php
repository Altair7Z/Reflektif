<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTagRequest;
use App\Http\Requests\UpdateTagRequest;
use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminTagController extends Controller
{
    /**
     * Menampilkan daftar master tag jurnal beserta jumlah penggunaannya.
     */
    public function index(Request $request): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        $statusFilter = $request->string('status')->trim()->toString();
        $searchTerm = trim($request->string('q')->toString());

        $tags = Tag::query()
            ->withCount('journalEntries')
            ->when($statusFilter === 'active', fn ($query) => $query->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($searchTerm !== '', function ($query) use ($searchTerm): void {
                $query->where('name', 'like', '%'.addcslashes($searchTerm, '\\%_').'%');
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $tagCounts = [
            'total' => Tag::count(),
            'active' => Tag::where('is_active', true)->count(),
            'inactive' => Tag::where('is_active', false)->count(),
        ];

        return view('admin.tag', [
            'tags' => $tags,
            'activeStatus' => $statusFilter,
            'searchTerm' => $searchTerm,
            'tagCounts' => $tagCounts,
        ]);
    }

    /**
     * Menampilkan formulir pembuatan tag baru.
     */
    public function create(Request $request): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        return view('admin.tag-baru');
    }

    /**
     * Menyimpan tag baru yang unik dengan status aktif default bila tidak dikirim.
     */
    public function store(StoreTagRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Tag::create([
            'name' => $validated['name'],
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return redirect()->route('admin.tags.index')
            ->with('success', 'Tag berhasil ditambahkan.');
    }

    /**
     * Menampilkan formulir penyuntingan tag.
     */
    public function edit(Request $request, Tag $tag): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        return view('admin.tag-edit', [
            'tag' => $tag,
        ]);
    }

    /**
     * Memperbarui nama atau status aktif tag.
     */
    public function update(UpdateTagRequest $request, Tag $tag): RedirectResponse
    {
        $validated = $request->validated();

        if (array_key_exists('is_active', $validated)) {
            $validated['is_active'] = (bool) $validated['is_active'];
        }

        if ($validated !== []) {
            $tag->update($validated);
        }

        return redirect()->route('admin.tags.index')
            ->with('success', 'Tag berhasil diperbarui.');
    }

    /**
     * Menonaktifkan tag tanpa menghapus fisik atau melepas relasi tag pada jurnal lama.
     */
    public function deactivate(Request $request, Tag $tag): RedirectResponse
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        $tag->update([
            'is_active' => false,
        ]);

        return redirect()->route('admin.tags.index')
            ->with('success', 'Tag berhasil dinonaktifkan.');
    }

    /**
     * Menghapus tag nonaktif yang belum pernah dipakai jurnal mana pun.
     */
    public function purge(Request $request, Tag $tag): RedirectResponse
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        if ($tag->is_active || $tag->journalEntries()->exists()) {
            return redirect()->route('admin.tags.index')
                ->withErrors(['tag' => 'Hanya tag nonaktif yang belum dipakai jurnal yang dapat dihapus.']);
        }

        $tag->delete();

        return redirect()->route('admin.tags.index')
            ->with('success', 'Tag nonaktif yang belum terpakai berhasil dihapus.');
    }
}
