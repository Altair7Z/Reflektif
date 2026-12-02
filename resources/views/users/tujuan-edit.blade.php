@extends('layout.app')

@section('title', 'Edit Tujuan — Reflektif')

@php
    $linkedJournalIds = old('journal_entry_ids', $goal->journalEntries->modelKeys());
    $currentStatus = old('status', $goal->status);
@endphp

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <p class="small rf-text-subtle mb-2">
            <a href="{{ route('journals.index') }}" class="rf-text-muted text-decoration-none">Catatan</a>
            /
            <a href="{{ route('goals.index') }}" class="rf-text-muted text-decoration-none">Tujuan Pertumbuhan</a>
            /
            <a href="{{ route('goals.show', $goal) }}" class="rf-text-muted text-decoration-none">{{ $goal->title }}</a>
        </p>

        <header class="mb-4">
            <h1 class="h2 fw-bold mb-1">Edit Tujuan</h1>
            <p class="rf-text-muted small mb-0">Tujuan ini bersifat pribadi. Kamu bisa mengubahnya kapan saja.</p>
        </header>

        <div class="row g-4">
            <div class="col-12 col-lg-8">
                @if ($errors->any())
                    <div class="rf-alert-danger small mb-3" role="alert">
                        <p class="fw-bold mb-1">Perubahan tujuan belum dapat disimpan</p>
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('goals.update', $goal) }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="rf-card p-3 mb-3">
                        <label for="goal-title" class="rf-label">Nama tujuan *</label>
                        <input id="goal-title" name="title" type="text" maxlength="150" required
                            value="{{ old('title', $goal->title) }}" class="form-control rf-input">
                    </div>

                    <div class="rf-card p-3 mb-3">
                        <label for="goal-description" class="rf-label">Deskripsi</label>
                        <textarea id="goal-description" name="description" rows="3"
                            class="form-control rf-input">{{ old('description', $goal->description) }}</textarea>
                    </div>

                    <div class="rf-card p-3 mb-3">
                        <label for="goal-target-date" class="rf-label">Target tanggal &middot; opsional</label>
                        <input id="goal-target-date" name="target_date" type="date"
                            value="{{ old('target_date', $goal->target_date?->format('Y-m-d')) }}"
                            class="form-control rf-input">
                    </div>

                    <div class="rf-card p-3 mb-3">
                        <label for="goal-status" class="rf-label">Status</label>
                        <select id="goal-status" name="status" class="form-select rf-input" required>
                            <option value="active" @selected($currentStatus === 'active')>Aktif</option>
                            <option value="completed" @selected($currentStatus === 'completed')>Selesai</option>
                            <option value="archived" @selected($currentStatus === 'archived')>Diarsipkan</option>
                        </select>
                    </div>

                    @if ($journalEntries->isNotEmpty())
                        <div class="rf-card p-3 mb-4">
                            <span class="rf-label mb-2">Jurnal yang ditautkan</span>
                            <div class="d-flex flex-column gap-2" style="max-height: 220px; overflow-y: auto;">
                                @foreach ($journalEntries as $entry)
                                    <label class="d-flex align-items-center gap-2 small" style="cursor: pointer;">
                                        <input type="checkbox" name="journal_entry_ids[]" value="{{ $entry->id }}"
                                            @checked(in_array($entry->id, $linkedJournalIds))
                                            class="form-check-input m-0">
                                        <span>{{ $entry->title }} ({{ $entry->created_at?->translatedFormat('d M Y') }})</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="rf-btn-primary">Simpan Perubahan</button>
                        <a href="{{ route('goals.show', $goal) }}" class="rf-btn-secondary">Batal</a>
                    </div>
                </form>
            </div>

            <aside class="col-12 col-lg-4">
                <div class="rf-card p-4">
                    <h2 class="h6 fw-bold mb-2">Berjalan dengan ritmemu</h2>
                    <p class="rf-text-muted small lh-base mb-0">
                        Satu jurnal dapat dikaitkan ke beberapa tujuan. Tujuan bukan daftar tugas dan tidak memiliki poin atau peringkat.
                    </p>
                </div>
            </aside>
        </div>
    </main>
@endsection
