@extends('layout.app')

@section('title', ($author?->name ?? 'Profil Penulis') . ' — Reflektif')

@section('content')
    @auth
        <x-member-navbar />
    @else
        <x-navbar />
    @endauth

    <main class="rf-container py-5">
        @if ($author)
            {{-- Header Profil Penulis --}}
            <section class="rf-card p-4 p-md-5 mb-5">
                <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-4">
                    <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-4">
                        <x-user-avatar :user="$author" :size="88" extra-class="fs-2" />
                        <div style="max-width: 640px;">
                            <h1 class="h3 fw-bold mb-1">{{ $author->name }}</h1>
                            <p class="rf-text-subtle small mb-2">{{ '@' . $author->username }}</p>
                            <p class="rf-text-muted small lh-base mb-0">
                                {{ $author->bio ?: 'Menulis dan bertumbuh lewat catatan refleksi harian di Reflektif.' }}
                            </p>
                        </div>
                    </div>

                    <div class="border-top border-md-top-0 border-start-md rf-border-divider pt-3 pt-md-0 ps-md-5 text-md-center">
                        <div class="h2 fw-bold rf-text-olive mb-1">{{ $publicJournalCount }}</div>
                        <div class="rf-text-muted small fw-medium">Jurnal Publik</div>
                    </div>
                </div>
            </section>

            {{-- Jurnal Publik Terbaru --}}
            <section aria-labelledby="author-journals-title">
                <div class="border-bottom rf-border-divider pb-2 mb-4">
                    <h2 id="author-journals-title" class="h5 fw-bold mb-0">Jurnal Publik Terbaru</h2>
                </div>

                <div class="row g-4">
                    @forelse ($journals as $journal)
                        <div class="col-12 col-md-4">
                            <article class="rf-card rf-card-hover p-4 h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                        <div class="d-flex align-items-center gap-2 text-truncate">
                                            <x-user-avatar :user="$author" :size="28" font-size="0.75rem" :decorative="true" />
                                            <span class="small fw-semibold text-truncate">{{ $author->name }}</span>
                                        </div>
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
                                Penulis ini belum memiliki jurnal yang dibagikan ke Public Garden.
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>
        @else
            <div class="rf-card p-5 text-center">
                <h1 class="h5 fw-bold mb-2">Belum Ada Profil Penulis Publik</h1>
                <p class="rf-text-muted small mb-4">
                    Silakan jelajahi Public Garden untuk menemukan jurnal komunitas ketika sudah dipublikasikan.
                </p>
                <a href="{{ route('public-garden') }}" class="rf-btn-primary">
                    Jelajahi Public Garden
                </a>
            </div>
        @endif
    </main>
@endsection
