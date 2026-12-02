@extends('layout.app')

@section('title', 'Reflektif — Ruang Tenang untuk Menulis & Merefleksikan Jurnal')

@section('content')
    @auth
        <x-member-navbar />
    @else
        <x-navbar />
    @endauth

    <main class="rf-container py-5">
        {{-- Hero Section --}}
        <section class="mx-auto text-center py-4 py-md-5" style="max-width: 680px;" aria-labelledby="hero-title">
            <h1 id="hero-title" class="display-4 fw-bold mb-3">Reflektif</h1>
            <p class="rf-text-muted fs-5 lh-base mb-4">
                Ruang tenang untuk menulis, merefleksikan, dan berbagi jurnal. Mulai langkah pertama merapikan
                pikiran Anda dalam kesunyian yang bermakna.
            </p>
            <div class="d-flex flex-wrap justify-content-center gap-3">
                @auth
                    <a href="{{ auth()->user()->hasRole('member') ? route('journals.create') : route('dashboard') }}"
                        class="rf-btn-primary px-4 py-2.5">
                        Mulai Menulis
                    </a>
                @else
                    <a href="{{ route('register') }}" class="rf-btn-primary px-4 py-2.5">
                        Mulai Menulis
                    </a>
                @endauth
                <a href="{{ route('public-garden') }}" class="rf-btn-secondary px-4 py-2.5">
                    Jelajahi Public Garden
                </a>
            </div>
        </section>

        <hr class="my-5 rf-border-divider opacity-100">

        {{-- Jurnal Publik Terbaru --}}
        <section id="public-garden" aria-labelledby="recent-title">
            <div class="d-flex align-items-center justify-content-between mb-4">
                <h2 id="recent-title" class="h4 fw-bold mb-0">Jurnal Publik Terbaru</h2>
                <a href="{{ route('public-garden') }}" class="small fw-semibold rf-text-olive text-decoration-none">
                    Lihat Semua
                </a>
            </div>

            <div class="row g-4">
                @forelse ($recentJournals ?? collect() as $journal)
                    <div class="col-12 col-md-4">
                        <article class="rf-card rf-card-hover p-4 h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                    <a href="{{ route('profil-penulis-guest', ['username' => $journal->user->username]) }}"
                                        class="d-flex align-items-center gap-2 text-decoration-none text-dark text-truncate">
                                        <x-user-avatar :user="$journal->user" :size="28" font-size="0.75rem" :decorative="true" />
                                        <span class="small fw-semibold text-truncate">{{ $journal->user->name }}</span>
                                    </a>
                                    <time class="rf-text-subtle flex-shrink-0" style="font-size: 0.75rem;"
                                        datetime="{{ ($journal->published_at ?? $journal->created_at)?->toDateString() }}">
                                        {{ ($journal->published_at ?? $journal->created_at)?->translatedFormat('d M Y') }}
                                    </time>
                                </div>

                                <h3 class="h5 fw-bold lh-sm mb-2">
                                    <a href="{{ route('public-garden.show', $journal) }}"
                                        class="text-decoration-none text-dark">
                                        {{ $journal->title }}
                                    </a>
                                </h3>

                                <p class="rf-text-muted small lh-base mb-0">
                                    {{ \App\Support\JournalContent::excerpt($journal->content_encrypted, 140) }}
                                </p>
                            </div>

                            @if ($journal->tags->isNotEmpty())
                                <div class="d-flex flex-wrap gap-2 mt-4">
                                    @foreach ($journal->tags->take(3) as $tag)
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
                            Belum ada jurnal publik yang dibagikan di Public Garden.
                        </div>
                    </div>
                @endforelse
            </div>
        </section>
    </main>

    @guest
        <x-footer />
    @endguest
@endsection
