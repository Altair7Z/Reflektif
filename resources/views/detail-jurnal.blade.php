@extends('layout.app')

@section('title', $journalEntry->title . ' — Public Garden — Reflektif')

@section('content')
    @auth
        <x-member-navbar />
    @else
        <x-navbar />
    @endauth

    <main class="rf-container py-5">
        {{-- Breadcrumb --}}
        <div class="mb-4">
            @auth
                <nav class="small rf-text-muted d-flex align-items-center gap-2" aria-label="Breadcrumb">
                    <a href="{{ route('public-garden') }}" class="text-decoration-none rf-text-muted">Public Garden</a>
                    <span>/</span>
                    <span class="fw-semibold rf-text-olive">{{ \Illuminate\Support\Str::limit($journalEntry->title, 50) }}</span>
                </nav>
            @else
                <a href="{{ route('public-garden') }}" class="small fw-semibold rf-text-olive text-decoration-none">
                    &larr; Kembali ke Public Garden
                </a>
            @endauth
        </div>

        @if (session('success'))
            <div class="rf-alert-success small mb-4">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="rf-alert-danger small mb-4">{{ session('error') }}</div>
        @endif

        @auth
            @if (auth()->user()->hasRole('member'))
                <x-report-modal />
            @endif
        @endauth

        <div class="row g-5">
            {{-- Konten Jurnal & Komentar --}}
            <article class="col-12 col-lg-8">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                    <a href="{{ route('profil-penulis-guest', ['username' => $author->username]) }}"
                        class="d-flex align-items-center gap-3 text-decoration-none text-dark">
                        <x-user-avatar :user="$author" :size="40" />
                        <div>
                            <div class="small fw-bold">{{ $author->name }}</div>
                            <div class="rf-text-subtle" style="font-size: 0.75rem;">{{ '@' . $author->username }}</div>
                        </div>
                    </a>

                    <span class="rf-text-subtle small">
                        Dipublikasikan pada
                        {{ ($journalEntry->published_at ?? $journalEntry->created_at)?->translatedFormat('d M Y') }}
                    </span>
                </div>

                <h1 class="h2 fw-bold lh-sm mb-3">{{ $journalEntry->title }}</h1>

                @if ($journalEntry->tags->isNotEmpty())
                    <div class="d-flex flex-wrap gap-2 mb-4">
                        @foreach ($journalEntry->tags as $tag)
                            <a href="{{ route('public-garden', ['tag' => $tag->name]) }}" class="rf-tag">
                                #{{ $tag->name }}
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="lh-lg mb-5 rf-rich-content">{!! \App\Support\JournalContent::toSafeHtml($journalEntry->content_encrypted) !!}</div>

                <hr class="my-5 rf-border-divider opacity-100">

                {{-- Bagian Komentar --}}
                <section aria-labelledby="komentar-title">
                    <h2 id="komentar-title" class="h5 fw-bold mb-4">
                        Komentar ({{ $comments->count() }})
                    </h2>

                    <div class="d-flex flex-column gap-3">
                        @forelse ($comments as $comment)
                            <div class="rf-card p-3">
                                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <x-user-avatar :user="$comment->user" :size="32" font-size="0.75rem" :decorative="true" />
                                        <div>
                                            <div class="small fw-bold">{{ $comment->user->name }}</div>
                                            <div class="rf-text-subtle" style="font-size: 0.75rem;">
                                                {{ $comment->created_at?->diffForHumans() }}
                                            </div>
                                        </div>
                                    </div>

                                    @auth
                                        <div class="d-flex align-items-center gap-3 small">
                                            @if (auth()->id() === $comment->user_id)
                                                <button type="button" onclick="toggleEditComment({{ $comment->id }})"
                                                    class="btn btn-link p-0 text-decoration-none small fw-semibold rf-text-olive">
                                                    Edit
                                                </button>
                                            @endif
                                            @if (auth()->user()->hasRole('member'))
                                                <button type="button"
                                                    onclick="openReportModalFromBtn(this)"
                                                    data-report-type="comment"
                                                    data-report-id="{{ $comment->id }}"
                                                    data-report-title="{{ 'Komentar oleh ' . $comment->user->name }}"
                                                    data-report-meta="{{ \Illuminate\Support\Str::limit($comment->body, 100) }}"
                                                    class="btn btn-link p-0 text-decoration-none small fw-semibold text-dark">
                                                    Laporkan
                                                </button>
                                            @endif
                                        </div>
                                    @endauth
                                </div>

                                <p class="small lh-base mb-0" style="white-space: pre-line;">{{ $comment->body }}</p>

                                @auth
                                    @if (auth()->id() === $comment->user_id)
                                        <form id="edit-comment-form-{{ $comment->id }}"
                                            action="{{ route('comments.update', $comment) }}" method="POST"
                                            style="display: none;" class="mt-3 pt-3 border-top rf-border-divider">
                                            @csrf
                                            @method('PUT')
                                            <textarea name="body" rows="2" required class="form-control rf-input mb-2">{{ $comment->body }}</textarea>
                                            <div class="d-flex justify-content-end gap-2">
                                                <button type="button" onclick="toggleEditComment({{ $comment->id }})"
                                                    class="rf-btn-secondary py-1 px-3 small">Batal</button>
                                                <button type="submit" class="rf-btn-primary py-1 px-3 small">Simpan</button>
                                            </div>
                                        </form>
                                    @endif
                                @endauth
                            </div>
                        @empty
                            <div class="rf-card p-4 rf-text-muted small">
                                Belum ada komentar pada jurnal ini.
                            </div>
                        @endforelse
                    </div>

                    @auth
                        @if (auth()->user()->hasRole('member'))
                            <form action="{{ route('comments.store') }}" method="POST"
                                class="rf-card p-3 mt-4 d-flex align-items-center gap-3">
                                @csrf
                                <input type="hidden" name="journal_entry_id" value="{{ $journalEntry->id }}">
                                <x-user-avatar :user="auth()->user()" :size="32" font-size="0.75rem" :decorative="true" />
                                <input type="text" name="body" value="{{ old('body') }}"
                                    placeholder="Tulis komentar untuk mendukung atau berdiskusi..." required
                                    class="form-control border-0 bg-transparent shadow-none p-0 small">
                                <button type="submit" class="rf-btn-primary py-1 px-3 small flex-shrink-0">Kirim</button>
                            </form>
                            @error('body')
                                <div class="text-danger small mt-2">{{ $message }}</div>
                            @enderror
                        @endif
                    @else
                        <div class="mt-4 p-4 text-center rounded-3 border rf-border-divider"
                            style="background-color: var(--rf-surface-muted);">
                            <p class="fw-bold small mb-1">Masuk untuk meninggalkan komentar</p>
                            <p class="rf-text-muted small mb-0">
                                Mari berdiskusi hangat dan mendukung penulis. Silakan
                                <a href="{{ route('login') }}" class="fw-semibold rf-text-olive">Masuk</a>
                                atau
                                <a href="{{ route('register') }}" class="fw-semibold rf-text-olive">Daftar akun baru</a>.
                            </p>
                        </div>
                    @endauth
                </section>
            </article>

            {{-- Sidebar Penulis --}}
            <aside class="col-12 col-lg-4">
                <div class="ps-lg-4 border-start-lg rf-border-divider d-flex flex-column gap-4">
                    <div>
                        <h2 class="h6 fw-bold mb-3">Tentang Penulis</h2>
                        <div class="rf-card p-4">
                            <p class="rf-text-muted small lh-base mb-3">
                                {{ $author->bio ?: 'Penulis ini membagikan refleksi hariannya secara terbuka di Public Garden Reflektif.' }}
                            </p>
                            <a href="{{ route('profil-penulis-guest', ['username' => $author->username]) }}"
                                class="rf-btn-outline-olive w-100">
                                Lihat Profil Publik
                            </a>
                        </div>
                    </div>

                    @if ($journalEntry->energy_score !== null)
                        <div>
                            <h2 class="h6 fw-bold mb-3">Energy Score Penulis</h2>
                            <div class="rf-card p-4">
                                <p class="rf-text-muted small mb-2">Energi Hari Ini:</p>
                                <div class="d-flex align-items-center gap-3">
                                    <span class="rf-energy-badge">
                                        {{ $journalEntry->energy_score > 0 ? '+' . $journalEntry->energy_score : $journalEntry->energy_score }}
                                    </span>
                                    <span class="small fw-semibold">
                                        @if ($journalEntry->energy_score >= 3)
                                            Sangat Produktif &amp; Damai
                                        @elseif ($journalEntry->energy_score >= 1)
                                            Cukup Baik &amp; Terjaga
                                        @elseif ($journalEntry->energy_score === 0)
                                            Stabil &amp; Netral
                                        @else
                                            Butuh Ruang Pemulihan
                                        @endif
                                    </span>
                                </div>
                            </div>
                        </div>
                    @endif

                    @auth
                        @if (auth()->user()->hasRole('member'))
                            <div>
                                <button type="button"
                                    onclick="openReportModalFromBtn(this)"
                                    data-report-type="journal"
                                    data-report-id="{{ $journalEntry->id }}"
                                    data-report-title="{{ $journalEntry->title }}"
                                    data-report-meta="{{ 'Jurnal publik • ' . ($journalEntry->published_at ?? $journalEntry->created_at)?->translatedFormat('d M Y') . ' • ' . $author->name }}"
                                    class="rf-btn-secondary">
                                    Laporkan Jurnal
                                </button>
                            </div>
                        @endif
                    @endauth
                </div>
            </aside>
        </div>
    </main>

    @auth
        @push('scripts')
            <script>
                function toggleEditComment(id) {
                    const form = document.getElementById('edit-comment-form-' + id);
                    if (!form) return;
                    form.style.display = form.style.display === 'none' ? 'block' : 'none';
                }
            </script>
        @endpush
    @endauth
@endsection
