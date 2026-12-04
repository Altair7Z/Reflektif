@extends('layout.app')

@section('title', 'Catatan — Reflektif')

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="h2 fw-bold mb-1">Catatan</h1>
                <p class="rf-text-muted small mb-0">Koleksi refleksi dan jurnal harianmu</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <a href="{{ route('goals.index') }}" class="small fw-semibold rf-text-olive text-decoration-none">
                    Tujuan Pertumbuhan
                </a>
                <a href="{{ route('journals.create') }}" class="rf-btn-primary">
                    Buat Jurnal
                </a>
            </div>
        </header>

        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status" aria-live="polite">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="rf-alert-danger small mb-4" role="alert">
                {{ session('error') }}
            </div>
        @endif

        @if ($recallNotificationsEnabled && $recallEligibleJournals->isNotEmpty())
            <section class="rf-card p-4 mb-4" aria-labelledby="recall-heading">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                    <div>
                        <h2 id="recall-heading" class="h6 fw-bold mb-1">Waktunya menengok kembali jurnalmu</h2>
                        <p class="rf-text-muted small mb-0">
                            Ada {{ $recallEligibleJournals->count() }} jurnal yang memenuhi syarat untuk direfleksikan kembali.
                        </p>
                    </div>
                    <a href="{{ route('journals.recall.index') }}" class="small fw-semibold rf-text-olive">
                        Lihat pengingat
                    </a>
                </div>
            </section>
        @endif

        @if ($errors->any())
            <div class="rf-alert-danger small mb-4" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Filter & Search Bar --}}
        <section aria-label="Filter jurnal"
            class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 border-bottom rf-border-divider pb-3 mb-4">
            <nav class="d-flex flex-wrap align-items-center gap-4" aria-label="Filter catatan">
                @foreach ($filters as $filterKey => $filterLabel)
                    <a href="{{ route('journals.index', ['filter' => $filterKey, 'q' => $searchTerm]) }}"
                        class="rf-tab-link {{ $activeFilter === $filterKey ? 'active' : '' }}"
                        @if ($activeFilter === $filterKey) aria-current="page" @endif>
                        {{ $filterLabel }}
                    </a>
                @endforeach
            </nav>

            <form action="{{ route('journals.index') }}" method="GET" role="search" style="min-width: 280px;">
                <input type="hidden" name="filter" value="{{ $activeFilter }}">
                <div class="input-group">
                    <span class="input-group-text rf-input border-end-0 rf-text-subtle">
                        <i class="fa-solid fa-magnifying-glass small"></i>
                    </span>
                    <input id="journal-search" name="q" type="search" value="{{ $searchTerm }}"
                        placeholder="Cari jurnal..." aria-label="Cari jurnal"
                        class="form-control rf-input border-start-0">
                </div>
            </form>
        </section>

        {{-- Daftar Jurnal --}}
        <section aria-label="Daftar jurnal" class="d-flex flex-column gap-3">
            @forelse ($journals as $journal)
                <article class="rf-card rf-card-hover p-4">
                    <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-2">
                        <h2 class="h5 fw-bold mb-0 rf-wrap-anywhere">
                            <a href="{{ route('journals.show', $journal) }}" class="text-decoration-none text-dark">
                                {{ $journal->title }}
                            </a>
                        </h2>
                        <div class="d-flex align-items-center gap-3 flex-shrink-0">
                            <time class="rf-text-subtle small" datetime="{{ $journal->created_at?->toDateString() }}">
                                {{ $journal->created_at?->translatedFormat('d M Y') }}
                            </time>
                            @php
                                $journalLabel = $journal->status === 'draft'
                                    ? 'Draft'
                                    : ($journal->status === 'archived' ? 'Arsip' : ucfirst($journal->visibility));
                            @endphp
                            <span class="{{ $journal->status === 'draft' ? 'rf-badge-olive' : 'rf-badge-neutral' }}">
                                {{ $journalLabel }}
                            </span>
                        </div>
                    </div>

                    <p class="rf-text-muted small lh-base mb-0 rf-wrap-anywhere">
                        {{ \App\Support\JournalContent::excerpt($journal->content_encrypted, 220) }}
                    </p>

                    @if ($journal->tags->isNotEmpty())
                        <div class="d-flex flex-wrap gap-2 mt-3" aria-label="Tag jurnal">
                            @foreach ($journal->tags as $tag)
                                <span class="rf-tag">#{{ $tag->name }}</span>
                            @endforeach
                        </div>
                    @endif

                    <div class="d-flex justify-content-end gap-3 mt-3 small">
                        <a href="{{ route('journals.show', $journal) }}" class="rf-text-muted text-decoration-underline">
                            Lihat detail
                        </a>
                        @if ($journal->status !== 'archived')
                            <a href="{{ route('journals.edit', $journal) }}" class="rf-text-muted text-decoration-underline">
                                Edit
                            </a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="rf-card p-5 text-center" style="border-style: dashed;">
                    <h2 class="h5 fw-bold mb-2">Belum ada jurnal yang cocok</h2>
                    <p class="rf-text-muted small mb-4">
                        Coba ubah filter atau kata pencarian, atau mulai menulis jurnal baru.
                    </p>
                    <a href="{{ route('journals.create') }}" class="rf-btn-primary">
                        Tulis jurnal
                    </a>
                </div>
            @endforelse
        </section>

        @if ($journals->hasPages())
            <nav class="mt-4 pt-3 border-top rf-border-divider" aria-label="Navigasi halaman jurnal">
                {{ $journals->links() }}
            </nav>
        @endif
    </main>
@endsection
