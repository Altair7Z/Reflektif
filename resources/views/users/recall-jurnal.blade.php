@extends('layout.app')

@section('title', 'Journal Recall — Reflektif')

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <nav class="small rf-text-subtle d-flex align-items-center gap-2 mb-3" aria-label="Breadcrumb">
            <a href="{{ route('dashboard') }}" class="rf-text-muted text-decoration-none">Beranda</a>
            <span>/</span>
            <a href="{{ route('journals.index') }}" class="rf-text-muted text-decoration-none">Catatan</a>
            <span>/</span>
            <span class="fw-semibold rf-text-olive" aria-current="page">Journal Recall</span>
        </nav>

        <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="h2 fw-bold mb-1">Journal Recall</h1>
                <p class="rf-text-muted small mb-0">
                    Jurnal lama yang siap dibaca dan direfleksikan kembali dengan perspektif baru hari ini.
                </p>
            </div>
            <a href="{{ route('settings.recall.edit') }}" class="rf-btn-secondary">
                Pengaturan Recall
            </a>
        </header>

        @if (! $recallNotificationsEnabled)
            <div class="rf-card-soft p-4 mb-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                <div>
                    <p class="fw-bold small mb-1">Pengingat recall di Beranda sedang dinonaktifkan</p>
                    <p class="rf-text-muted small mb-0">
                        Kamu tetap dapat meninjau jurnal lama yang memenuhi syarat secara manual melalui halaman ini.
                    </p>
                </div>
                <a href="{{ route('settings.recall.edit') }}" class="rf-btn-outline-olive flex-shrink-0">
                    Aktifkan Pengingat
                </a>
            </div>
        @endif

        <section class="d-flex flex-column gap-3" aria-label="Daftar jurnal layak recall">
            @forelse ($recallJournals as $journal)
                <article class="rf-card rf-card-hover p-4">
                    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                        <div class="min-w-0 flex-grow-1">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <span class="rf-badge-olive">Layak Recall</span>
                                @if ($journal->reflectionPrompt)
                                    <span class="rf-badge-neutral">{{ $journal->reflectionPrompt->title }}</span>
                                @endif
                                <span class="rf-text-subtle small">
                                    Terakhir dibuka {{ $journal->last_owner_opened_at?->translatedFormat('d M Y') ?? '-' }}
                                    @if ($journal->last_owner_opened_at)
                                        &middot; {{ (int) $journal->last_owner_opened_at->diffInDays(now()) }} hari lalu
                                    @endif
                                </span>
                            </div>

                            <h2 class="h5 fw-bold mb-2">
                                <a href="{{ route('journals.show', $journal) }}" class="text-decoration-none text-dark">
                                    {{ $journal->title }}
                                </a>
                            </h2>

                            <p class="rf-text-muted small lh-base mb-0">
                                {{ \App\Support\JournalContent::excerpt($journal->content_encrypted, 190) }}
                            </p>

                            @if ($journal->tags->isNotEmpty())
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    @foreach ($journal->tags as $tag)
                                        <span class="rf-tag">#{{ $tag->name }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="flex-shrink-0">
                            <a href="{{ route('journals.show', $journal) }}" class="rf-btn-primary">
                                Buka Jurnal &amp; Refleksi
                            </a>
                        </div>
                    </div>
                </article>
            @empty
                <div class="rf-card p-5 text-center">
                    <h2 class="h5 fw-bold mb-2">Belum ada jurnal yang siap untuk recall</h2>
                    <p class="rf-text-muted small mb-4">
                        Jurnal terbit yang belum dibuka kembali selama 30 hari atau menandai recall pending akan muncul di sini.
                    </p>
                    <a href="{{ route('journals.index') }}" class="rf-btn-secondary">
                        Kembali ke Catatan
                    </a>
                </div>
            @endforelse
        </section>

        @if ($recallJournals->hasPages())
            <div class="mt-4 pt-3 border-top rf-border-divider">
                {{ $recallJournals->links() }}
            </div>
        @endif
    </main>
@endsection
