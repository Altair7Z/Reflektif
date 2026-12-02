@extends('layout.app')

@section('title', 'Public Garden — Reflektif')

@section('content')
    @auth
        <x-member-navbar />
    @else
        <x-navbar />
    @endauth

    <main class="rf-container py-5">
        {{-- Header & Search --}}
        <div class="d-flex flex-column flex-md-row align-items-md-end justify-content-between gap-3">
            <div>
                <h1 class="h2 fw-bold mb-1">Public Garden</h1>
                <p class="rf-text-muted small mb-0">
                    Temukan jurnal dan pelajaran hidup yang dibagikan hangat oleh komunitas
                </p>
            </div>

            <form action="{{ route('public-garden') }}" method="GET" style="min-width: 280px;">
                @if (($activeTopic ?? '') !== '')
                    <input type="hidden" name="topik" value="{{ $activeTopic }}">
                @endif
                @if (($activeTag ?? '') !== '')
                    <input type="hidden" name="tag" value="{{ $activeTag }}">
                @endif
                <div class="input-group">
                    <span class="input-group-text rf-input border-end-0 rf-text-subtle">
                        <i class="fa-solid fa-magnifying-glass small"></i>
                    </span>
                    <input type="search" name="q" value="{{ $search ?? '' }}"
                        placeholder="Cari inspirasi, tags, atau penulis..."
                        aria-label="Cari jurnal di Public Garden"
                        class="form-control rf-input border-start-0">
                </div>
            </form>
        </div>

        {{-- Filter Topik Tabs --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-bottom rf-border-divider pb-2 mt-4">
            <nav class="d-flex flex-wrap align-items-center gap-4" aria-label="Filter topik Public Garden">
                <a href="{{ route('public-garden', array_filter(['q' => $search ?? ''])) }}"
                    class="rf-tab-link {{ ($activeTopic ?? '') === '' && ($activeTag ?? '') === '' ? 'active' : '' }}">
                    Semua
                </a>

                @foreach ($topics ?? collect() as $topic)
                    <a href="{{ route('public-garden', array_filter(['topik' => $topic, 'q' => $search ?? ''])) }}"
                        class="rf-tab-link text-capitalize {{ ($activeTopic ?? '') === $topic ? 'active' : '' }}">
                        {{ $topic }}
                    </a>
                @endforeach
            </nav>

            @if (($activeTag ?? '') !== '')
                <div class="d-flex align-items-center gap-2 small">
                    <span class="rf-tag">Tag: #{{ $activeTag }}</span>
                    <a href="{{ route('public-garden', array_filter(['topik' => $activeTopic ?? '', 'q' => $search ?? ''])) }}"
                        class="fw-semibold rf-text-olive text-decoration-none">
                        Hapus filter
                    </a>
                </div>
            @endif
        </div>

        @if (session('report_submitted') || $errors->hasAny(['reason', 'description', 'journal_entry_id', 'comment_id']))
            <div class="mt-4">
                @auth
                    @if (auth()->user()->hasRole('member'))
                        <x-report-modal />
                    @endif
                @endauth
            </div>
        @endif

        {{-- Grid Jurnal Public Garden --}}
        <section class="row g-4 mt-2" aria-label="Daftar jurnal Public Garden">
            @forelse ($journals as $journal)
                <div class="col-12 col-md-6">
                    <article class="rf-card rf-card-hover p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                <a href="{{ route('profil-penulis-guest', ['username' => $journal->user->username]) }}"
                                    class="d-flex align-items-center gap-2 text-decoration-none text-dark text-truncate">
                                    <x-user-avatar :user="$journal->user" :size="28" font-size="0.75rem" :decorative="true" />
                                    <span class="small fw-semibold text-truncate">{{ $journal->user->name }}</span>
                                </a>

                                <div class="d-flex align-items-center gap-3 flex-shrink-0">
                                    <time class="rf-text-subtle" style="font-size: 0.75rem;"
                                        datetime="{{ ($journal->published_at ?? $journal->created_at)?->toDateString() }}">
                                        {{ ($journal->published_at ?? $journal->created_at)?->translatedFormat('d M Y') }}
                                    </time>

                                    @auth
                                        @if (auth()->user()->hasRole('member'))
                                            <button type="button"
                                                onclick="openReportModalFromBtn(this)"
                                                data-report-type="journal"
                                                data-report-id="{{ $journal->id }}"
                                                data-report-title="{{ $journal->title }}"
                                                data-report-meta="{{ 'Jurnal • ' . ($journal->published_at ?? $journal->created_at)?->translatedFormat('d M Y') . ' • ' . $journal->user->name }}"
                                                class="btn btn-link p-0 text-decoration-none small fw-semibold text-dark">
                                                Laporkan
                                            </button>
                                        @endif
                                    @endauth
                                </div>
                            </div>

                            <h2 class="h5 fw-bold lh-sm mb-2">
                                <a href="{{ route('public-garden.show', $journal) }}"
                                    class="text-decoration-none text-dark">
                                    {{ $journal->title }}
                                </a>
                            </h2>

                            <p class="rf-text-muted small lh-base mb-0">
                                {{ \App\Support\JournalContent::excerpt($journal->content_encrypted, 180) }}
                            </p>
                        </div>

                        @if ($journal->tags->isNotEmpty())
                            <div class="d-flex flex-wrap gap-2 mt-4">
                                @foreach ($journal->tags as $tag)
                                    <a href="{{ route('public-garden', ['tag' => $tag->name]) }}" class="rf-tag">
                                        #{{ $tag->name }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </article>
                </div>
            @empty
                <div class="col-12">
                    <div class="rf-card p-5 text-center rf-text-muted small">
                        Tidak ada jurnal di Public Garden yang sesuai dengan pencarian atau filter ini.
                    </div>
                </div>
            @endforelse
        </section>

        {{-- Pagination --}}
        @if ($journals->hasPages())
            <div class="d-flex justify-content-center gap-3 mt-5">
                @if ($journals->onFirstPage())
                    <span class="rf-btn-secondary opacity-50" style="cursor: not-allowed;">Sebelumnya</span>
                @else
                    <a href="{{ $journals->previousPageUrl() }}" class="rf-btn-secondary">Sebelumnya</a>
                @endif

                @if ($journals->hasMorePages())
                    <a href="{{ $journals->nextPageUrl() }}" class="rf-btn-primary">Muat Lebih Banyak</a>
                @else
                    <span class="rf-btn-secondary opacity-50" style="cursor: not-allowed;">Halaman Terakhir</span>
                @endif
            </div>
        @endif
    </main>

    @auth
        @if (auth()->user()->hasRole('member') && ! session('report_submitted') && ! $errors->hasAny(['reason', 'description', 'journal_entry_id', 'comment_id']))
            <x-report-modal />
        @endif
    @endauth

    @guest
        <x-footer />
    @endguest
@endsection
