<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReflectionGoalRequest;
use App\Http\Requests\UpdateReflectionGoalRequest;
use App\Models\ReflectionGoal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReflectionGoalController extends Controller
{
    /**
     * Menampilkan daftar tujuan refleksi milik pengguna yang sedang login.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ReflectionGoal::class);

        $status = $request->string('status')->trim()->toString();

        $rawCounts = $request->user()
            ->reflectionGoals()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $statusCounts = [
            'all' => (int) $rawCounts->sum(),
            'active' => (int) ($rawCounts['active'] ?? 0),
            'completed' => (int) ($rawCounts['completed'] ?? 0),
            'archived' => (int) ($rawCounts['archived'] ?? 0),
        ];

        $goals = $request->user()
            ->reflectionGoals()
            ->withCount('journalEntries')
            ->when(
                in_array($status, ['active', 'completed', 'archived'], true),
                fn ($query) => $query->where('status', $status)
            )
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('users.tujuan-pertumbuhan', [
            'goals' => $goals,
            'activeStatus' => $status,
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Menampilkan formulir pembuatan tujuan refleksi baru beserta daftar jurnal milik pengguna.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', ReflectionGoal::class);

        $journalEntries = $request->user()
            ->journalEntries()
            ->where('status', '!=', 'archived')
            ->latest()
            ->get(['id', 'title', 'status', 'created_at']);

        return view('users.tujuan-baru', [
            'journalEntries' => $journalEntries,
        ]);
    }

    /**
     * Menyimpan tujuan refleksi baru dan menautkan jurnal pilihan pemilik secara atomik.
     */
    public function store(StoreReflectionGoalRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $journalEntryIds = $validated['journal_entry_ids'] ?? [];

        $goal = DB::transaction(function () use ($request, $validated, $journalEntryIds): ReflectionGoal {
            // user_id dan status awal selalu ditetapkan oleh server
            $goal = $request->user()->reflectionGoals()->create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'status' => 'active',
                'target_date' => $validated['target_date'] ?? null,
            ]);

            if ($journalEntryIds !== []) {
                $goal->journalEntries()->sync(array_values(array_unique($journalEntryIds)));
            }

            return $goal;
        });

        return redirect()->route('goals.show', $goal)
            ->with('success', 'Tujuan refleksi berhasil dibuat.');
    }

    /**
     * Menampilkan detail tujuan refleksi beserta jurnal yang tertaut.
     */
    public function show(ReflectionGoal $reflectionGoal): View
    {
        Gate::authorize('view', $reflectionGoal);

        $reflectionGoal->load([
            'journalEntries' => fn ($query) => $query->latest(),
        ]);

        return view('users.tujuan-detail', [
            'goal' => $reflectionGoal,
        ]);
    }

    /**
     * Menampilkan formulir penyuntingan tujuan refleksi milik pengguna.
     */
    public function edit(Request $request, ReflectionGoal $reflectionGoal): View
    {
        Gate::authorize('update', $reflectionGoal);

        $reflectionGoal->load('journalEntries:id');

        $journalEntries = $request->user()
            ->journalEntries()
            ->where('status', '!=', 'archived')
            ->latest()
            ->get(['id', 'title', 'status', 'created_at']);

        return view('users.tujuan-edit', [
            'goal' => $reflectionGoal,
            'journalEntries' => $journalEntries,
        ]);
    }

    /**
     * Memperbarui tujuan refleksi (PUT penuh atau PATCH parsial) beserta pivot jurnal.
     */
    public function update(UpdateReflectionGoalRequest $request, ReflectionGoal $reflectionGoal): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $reflectionGoal, $validated): void {
            if ($request->isMethod('PUT')) {
                $reflectionGoal->update([
                    'title' => $validated['title'],
                    'description' => $validated['description'] ?? null,
                    'status' => $validated['status'],
                    'target_date' => $validated['target_date'] ?? null,
                ]);

                $reflectionGoal->journalEntries()->sync(array_values(array_unique($validated['journal_entry_ids'] ?? [])));

                return;
            }

            $attributes = Arr::except($validated, ['journal_entry_ids']);

            if ($attributes !== []) {
                $reflectionGoal->update($attributes);
            }

            // Pada PATCH, pivot hanya disinkronkan bila field journal_entry_ids memang dikirim
            if (array_key_exists('journal_entry_ids', $validated)) {
                $reflectionGoal->journalEntries()->sync(array_values(array_unique($validated['journal_entry_ids'] ?? [])));
            }
        });

        return redirect()->route('goals.show', $reflectionGoal)
            ->with('success', 'Tujuan refleksi berhasil diperbarui.');
    }

    /**
     * Mengarsipkan tujuan refleksi sebagai pengganti penghapusan permanen.
     */
    public function archive(ReflectionGoal $reflectionGoal): RedirectResponse
    {
        Gate::authorize('archive', $reflectionGoal);

        $reflectionGoal->update([
            'status' => 'archived',
        ]);

        return redirect()->route('goals.index')
            ->with('success', 'Tujuan refleksi berhasil diarsipkan.');
    }
}
