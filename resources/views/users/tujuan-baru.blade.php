@extends('layout.app')

@section('title', 'Buat Tujuan — Reflektif')

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <p class="small rf-text-subtle mb-2">
            <a href="{{ route('journals.index') }}" class="rf-text-muted text-decoration-none">Catatan</a>
            /
            <a href="{{ route('goals.index') }}" class="rf-text-muted text-decoration-none">Tujuan Pertumbuhan</a>
            /
            <span class="fw-semibold rf-text-olive">Buat Tujuan</span>
        </p>

        <header class="mb-4">
            <h1 class="h2 fw-bold mb-1">Buat Tujuan</h1>
            <p class="rf-text-muted small mb-0">Tujuan ini bersifat pribadi. Kamu bisa mengubahnya kapan saja.</p>
        </header>

        <div class="row g-4">
            <div class="col-12 col-lg-8">
                @if ($errors->any())
                    <div class="rf-alert-danger small mb-3" role="alert">
                        <p class="fw-bold mb-1">Tujuan belum dapat disimpan</p>
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('goals.store') }}" method="POST">
                    @csrf

                    <div class="rf-card p-3 mb-3">
                        <label for="goal-title" class="rf-label">Nama tujuan *</label>
                        <input id="goal-title" name="title" type="text" maxlength="150" required
                            value="{{ old('title') }}" placeholder="Contoh: Belajar lebih tenang"
                            class="form-control rf-input">
                    </div>

                    <div class="rf-card p-3 mb-3">
                        <label for="goal-description" class="rf-label">Deskripsi</label>
                        <textarea id="goal-description" name="description" rows="3"
                            placeholder="Apa yang ingin kamu pahami atau kembangkan?"
                            class="form-control rf-input">{{ old('description') }}</textarea>
                    </div>

                    <div class="rf-card p-3 mb-3">
                        <label for="goal-target-date" class="rf-label">Target tanggal &middot; opsional</label>
                        <input id="goal-target-date" name="target_date" type="date"
                            value="{{ old('target_date') }}" class="form-control rf-input">
                    </div>

                    @if ($journalEntries->isNotEmpty())
                        <div class="rf-card p-3 mb-4">
                            <span class="rf-label mb-2">Tautkan jurnal &middot; opsional</span>
                            <div class="d-flex flex-column gap-2" style="max-height: 220px; overflow-y: auto;">
                                @foreach ($journalEntries as $entry)
                                    <label class="d-flex align-items-center gap-2 small" style="cursor: pointer;">
                                        <input type="checkbox" name="journal_entry_ids[]" value="{{ $entry->id }}"
                                            @checked(in_array($entry->id, old('journal_entry_ids', [])))
                                            class="form-check-input m-0">
                                        <span>{{ $entry->title }} ({{ $entry->created_at?->translatedFormat('d M Y') }})</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="rf-btn-primary">Buat Tujuan</button>
                        <a href="{{ route('goals.index') }}" class="rf-btn-secondary">Batal</a>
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
