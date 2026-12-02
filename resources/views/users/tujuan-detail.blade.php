@extends('layout.app')

@section('title', $goal->title . ' — Tujuan Pertumbuhan — Reflektif')

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <p class="small rf-text-subtle mb-2">
            <a href="{{ route('journals.index') }}" class="rf-text-muted text-decoration-none">Catatan</a>
            /
            <a href="{{ route('goals.index') }}" class="rf-text-muted text-decoration-none">Tujuan Pertumbuhan</a>
        </p>

        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
        @endif

        <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="h2 fw-bold mb-1">{{ $goal->title }}</h1>
                <p class="rf-text-muted small mb-0">
                    {{ $goal->status === 'active' ? 'Aktif' : ($goal->status === 'completed' ? 'Selesai' : 'Diarsipkan') }}
                    &middot; Dibuat {{ $goal->created_at?->translatedFormat('d M Y') }}
                    &middot; Target: {{ $goal->target_date ? $goal->target_date->translatedFormat('d M Y') : 'Tanpa target tanggal' }}
                </p>
            </div>
            @if ($goal->status !== 'archived')
                <a href="{{ route('goals.edit', $goal) }}" class="rf-btn-secondary">Edit Tujuan</a>
            @endif
        </header>

        <section class="rf-card p-4 mb-4">
            <h2 class="h6 fw-bold mb-2">Arah refleksiku</h2>
            <p class="rf-text-muted small lh-base mb-0" style="white-space: pre-line;">
                {{ $goal->description ?: 'Belum ada deskripsi arah refleksi untuk tujuan ini.' }}
            </p>
        </section>

        @if ($goal->status !== 'archived')
            <div class="d-flex flex-wrap gap-2 mb-5">
                @if ($goal->status === 'active')
                    <form action="{{ route('goals.update', $goal) }}" method="POST" class="m-0">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="completed">
                        <button type="submit" class="rf-btn-primary">Tandai Selesai</button>
                    </form>
                @endif

                <form action="{{ route('goals.archive', $goal) }}" method="POST" class="m-0"
                    onsubmit="return confirm('Arsipkan tujuan ini?')">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="rf-btn-secondary">Arsipkan Tujuan</button>
                </form>
            </div>
        @endif

        <section aria-labelledby="goal-journals-title">
            <h2 id="goal-journals-title" class="h5 fw-bold mb-3">
                Jurnal terkait ({{ $goal->journalEntries->count() }})
            </h2>

            <div class="d-flex flex-column gap-3">
                @forelse ($goal->journalEntries as $entry)
                    <article class="rf-card p-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                        <div>
                            <h3 class="h6 fw-bold mb-1">{{ $entry->title }}</h3>
                            <p class="rf-text-muted small mb-0">
                                {{ $entry->created_at?->translatedFormat('d M Y') }}
                                &middot;
                                {{ $entry->status === 'draft' ? 'Draft' : ($entry->status === 'archived' ? 'Arsip' : ucfirst($entry->visibility)) }}
                            </p>
                        </div>
                        <a href="{{ route('journals.show', $entry) }}" class="rf-btn-secondary flex-shrink-0">
                            Buka Jurnal
                        </a>
                    </article>
                @empty
                    <div class="rf-card p-4 rf-text-muted small">
                        Belum ada jurnal yang dikaitkan ke tujuan ini.
                    </div>
                @endforelse
            </div>
        </section>
    </main>
@endsection
