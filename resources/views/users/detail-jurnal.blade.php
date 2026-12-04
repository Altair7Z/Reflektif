@extends('layout.app')

@section('title', $journalEntry->title . ' — Reflektif')

@php
    $recaps = $isOwner
        ? $journalEntry->aiInteractions->where('interaction_type', 'journal_recap')->sortByDesc('created_at')
        : collect();
    $latestRecap = $recaps->first();
    $isRecapOutdated = $latestRecap !== null
        && $latestRecap->source_journal_updated_at !== null
        && $journalEntry->updated_at !== null
        && $latestRecap->source_journal_updated_at->lt($journalEntry->updated_at);
    $socraticInteractions = $isOwner
        ? $journalEntry->aiInteractions->where('interaction_type', 'socratic')->sortByDesc('created_at')
        : collect();
@endphp

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <nav class="small rf-text-subtle d-flex flex-wrap align-items-center gap-2 mb-4" aria-label="Breadcrumb">
            @if ($isOwner)
                <a href="{{ route('journals.index') }}" class="rf-text-muted text-decoration-none">Catatan</a>
            @else
                <a href="{{ route('public-garden') }}" class="rf-text-muted text-decoration-none">Public Garden</a>
            @endif
            <span>/</span>
            <span class="fw-semibold rf-text-olive rf-wrap-anywhere" aria-current="page">{{ $journalEntry->title }}</span>
        </nav>

        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
        @endif

        @if (! $isOwner && $journalEntry->status === 'published' && $journalEntry->moderation_status === 'visible')
            <x-report-modal />
        @endif

        @if ($errors->any() && ! $errors->hasAny(['reason', 'description', 'journal_entry_id', 'comment_id']))
            <div class="rf-alert-danger small mb-4" role="alert">
                <p class="fw-semibold mb-1">Tindakan belum berhasil.</p>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-5">
            {{-- Kolom Konten Utama --}}
            <article class="col-12 col-xl-8 min-w-0">
                <header class="border-bottom rf-border-divider pb-4 mb-4">
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <x-user-avatar :user="$journalEntry->user" :size="40" :decorative="true" />
                            <div>
                                <div class="small fw-bold">{{ $journalEntry->user->name }}</div>
                                <div class="rf-text-subtle" style="font-size: 0.78rem;">
                                    {{ $journalEntry->published_at?->translatedFormat('d F Y') ?? $journalEntry->created_at?->translatedFormat('d F Y') }}
                                </div>
                            </div>
                        </div>

                        @if ($isOwner)
                            <div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('journals.export-pdf', $journalEntry) }}" class="rf-btn-secondary">
                                    <i class="fa-regular fa-file-pdf" aria-hidden="true"></i>
                                    <span>Ekspor PDF</span>
                                </a>
                                @if ($journalEntry->status !== 'archived')
                                    <a href="{{ route('journals.edit', $journalEntry) }}" class="rf-btn-secondary">
                                        Edit Jurnal
                                    </a>
                                    <form action="{{ route('journals.archive', $journalEntry) }}" method="POST"
                                        onsubmit="return confirm('Arsipkan jurnal ini? Jurnal tetap tersimpan dan tidak dapat diedit.')">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rf-btn-secondary">Arsipkan</button>
                                    </form>
                                @endif
                            </div>
                        @elseif ($journalEntry->status === 'published' && $journalEntry->moderation_status === 'visible')
                            <button type="button"
                                onclick="openReportModalFromBtn(this)"
                                data-report-type="journal"
                                data-report-id="{{ $journalEntry->id }}"
                                data-report-title="{{ $journalEntry->title }}"
                                data-report-meta="{{ 'Jurnal • ' . ($journalEntry->published_at ?? $journalEntry->created_at)?->translatedFormat('d M Y') . ' • ' . $journalEntry->user->name }}"
                                class="rf-btn-secondary">
                                Laporkan Jurnal
                            </button>
                        @endif
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <span class="rf-badge-olive">
                            {{ $journalEntry->status === 'draft' ? 'Draft' : ($journalEntry->status === 'archived' ? 'Diarsipkan' : 'Terbit') }}
                        </span>
                        <span class="rf-badge-neutral">{{ ucfirst($journalEntry->visibility) }}</span>
                        @if ($journalEntry->reflectionPrompt)
                            <span class="rf-badge-neutral">{{ $journalEntry->reflectionPrompt->title }}</span>
                        @endif
                    </div>

                    <h1 class="h2 fw-bold mb-3 rf-wrap-anywhere">{{ $journalEntry->title }}</h1>

                    @if ($journalEntry->tags->isNotEmpty())
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($journalEntry->tags as $tag)
                                <span class="rf-tag">#{{ $tag->name }}</span>
                            @endforeach
                        </div>
                    @endif
                </header>

                <div class="lh-lg mb-4 rf-rich-content">{!! \App\Support\JournalContent::toSafeHtml($journalEntry->content_encrypted) !!}</div>

                @if ($isOwner)
                    {{-- Pengaturan Visibilitas --}}
                    <section class="rf-card p-4 mt-4" aria-labelledby="visibility-heading">
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                            <div>
                                <h2 id="visibility-heading" class="h6 fw-bold mb-1">Visibilitas jurnal</h2>
                                <p class="rf-text-muted small mb-0">Pilih siapa yang dapat melihat jurnal ini.</p>
                            </div>
                            @if ($journalEntry->status !== 'archived')
                                <form class="d-flex flex-wrap align-items-center gap-2"
                                    action="{{ route('journals.visibility', $journalEntry) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <select name="visibility" aria-label="Visibilitas jurnal" class="form-select rf-input"
                                        style="width: auto;">
                                        <option value="private" @selected($journalEntry->visibility === 'private')>Pribadi</option>
                                        <option value="community" @selected($journalEntry->visibility === 'community')>Komunitas</option>
                                        <option value="public" @selected($journalEntry->visibility === 'public')>Publik</option>
                                    </select>
                                    <button type="submit" class="rf-btn-primary">Simpan</button>
                                </form>
                            @else
                                <span class="rf-text-muted small">Jurnal arsip bersifat baca saja.</span>
                            @endif
                        </div>
                    </section>
                @endif

                {{-- Komentar --}}
                <section class="mt-5 pt-4 border-top rf-border-divider" aria-labelledby="comments-heading">
                    <h2 id="comments-heading" class="h5 fw-bold mb-3">
                        Komentar ({{ $journalEntry->comments->count() }})
                    </h2>

                    <div class="d-flex flex-column gap-3">
                        @forelse ($journalEntry->comments as $comment)
                            <article class="rf-card p-3">
                                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <x-user-avatar :user="$comment->user" :size="32" font-size="0.75rem" :decorative="true" />
                                        <div>
                                            <div class="small fw-bold">{{ $comment->user->name }}</div>
                                            <time class="rf-text-subtle" style="font-size: 0.75rem;"
                                                datetime="{{ $comment->created_at?->toIso8601String() }}">
                                                {{ $comment->created_at?->diffForHumans() }}
                                            </time>
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center gap-3 small">
                                        @can('update', $comment)
                                            <button type="button" onclick="toggleEditComment({{ $comment->id }})"
                                                class="btn btn-link p-0 text-decoration-none small fw-semibold rf-text-olive">
                                                Edit
                                            </button>
                                        @endcan

                                        @if (! $isOwner && $journalEntry->status === 'published' && $journalEntry->moderation_status === 'visible')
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
                                </div>
                                <p class="small rf-text-muted lh-base mb-0 rf-wrap-anywhere" style="white-space: pre-line;">{{ $comment->body }}</p>
                                <x-comment-edit-form :comment="$comment" />
                            </article>
                        @empty
                            <div class="rf-card p-4 rf-text-muted small">Belum ada komentar.</div>
                        @endforelse
                    </div>

                    @can('create', [\App\Models\Comment::class, $journalEntry])
                        <form class="rf-card p-3 mt-4 d-flex flex-column gap-2"
                            action="{{ route('comments.store') }}" method="POST">
                            @csrf
                            <input type="hidden" name="comment_form" value="1">
                            <input type="hidden" name="journal_entry_id" value="{{ $journalEntry->id }}">
                            <div class="d-flex align-items-center gap-3">
                                <input id="comment-body" name="body" type="text" value="{{ old('body') }}"
                                    placeholder="Tulis komentar..." required
                                    class="form-control border-0 bg-transparent shadow-none p-0 small">
                                <button type="submit" class="rf-btn-primary py-1 px-3 small flex-shrink-0">Kirim</button>
                            </div>
                            @if (old('comment_form'))
                                @error('body')
                                    <div class="text-danger small">{{ $message }}</div>
                                @enderror
                            @endif
                        </form>
                    @else
                        <p class="rf-card p-3 mt-3 small rf-text-muted mb-0">
                            Jurnal ini tidak menerima komentar dari akunmu.
                        </p>
                    @endcan
                </section>

                @if ($isOwner)
                    {{-- Tindak Lanjut Refleksi & Riwayat (hanya owner) --}}
                    <section class="rf-card p-4 mt-5" aria-labelledby="followup-heading">
                        <div class="row g-4">
                            <div class="col-12 col-md-6">
                                <h2 id="followup-heading" class="h6 fw-bold mb-3">Tindak lanjut refleksi</h2>
                                @if ($journalEntry->status !== 'archived')
                                    <form action="{{ route('journals.followups.store', $journalEntry) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="followup_form" value="1">

                                        <div class="rf-card-soft p-3 mb-3">
                                            <div class="small fw-semibold mb-1">Refleksi baru</div>
                                            <textarea id="followup-body" name="body" rows="3"
                                                placeholder="Apa yang berubah dalam pemahamanmu?" required
                                                class="form-control border-0 bg-transparent shadow-none p-0 small">{{ old('body') }}</textarea>
                                        </div>
                                        @if (old('followup_form'))
                                            @error('body')
                                                <div class="text-danger small mb-2">{{ $message }}</div>
                                            @enderror
                                        @endif

                                        <div class="mb-3">
                                            <div class="small rf-text-muted mb-2">
                                                Energy baru: <strong id="followup-energy-label">Opsional</strong>
                                                @if ($journalEntry->energy_score !== null)
                                                    &middot; skor jurnal asli tetap {{ $journalEntry->energy_score > 0 ? '+' . $journalEntry->energy_score : $journalEntry->energy_score }}
                                                @endif
                                            </div>
                                            <input type="hidden" id="followup-energy" name="energy_score" value="{{ old('energy_score') }}">
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach (range(-5, 5) as $score)
                                                    <button type="button"
                                                        class="rf-energy-btn {{ (string) old('energy_score') === (string) $score ? 'active' : '' }}"
                                                        data-followup-score="{{ $score }}">
                                                        {{ $score > 0 ? '+' . $score : $score }}
                                                    </button>
                                                @endforeach
                                            </div>
                                            @if (old('followup_form'))
                                                @error('energy_score')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            @endif
                                        </div>

                                        <button type="submit" class="rf-btn-primary">
                                            {{ old('followup_form') && $errors->any() ? 'Coba Simpan Lagi' : 'Simpan Tindak Lanjut' }}
                                        </button>
                                    </form>
                                @else
                                    <p class="rf-text-muted small mb-0">Jurnal arsip tidak menerima tindak lanjut baru.</p>
                                @endif
                            </div>

                            <div class="col-12 col-md-6">
                                <h3 class="h6 fw-bold mb-3">Riwayat tindak lanjut</h3>

                                @if (old('followup_form') && $errors->any())
                                    <div class="rf-alert-danger small mb-3">
                                        <p class="fw-semibold mb-1">Belum tersimpan</p>
                                        <p class="mb-0">Periksa kembali isianmu. Isian tetap ada, lalu coba simpan lagi.</p>
                                    </div>
                                @endif

                                @forelse ($journalEntry->followups as $followup)
                                    <article class="border-start border-2 ps-3 mb-3"
                                        style="border-color: var(--rf-btn-primary) !important;">
                                        <div class="small fw-bold mb-1">
                                            {{ $followup->created_at?->translatedFormat('d M Y') }}
                                            @if ($followup->energy_score !== null)
                                                &middot; Energy {{ $followup->energy_score > 0 ? '+' . $followup->energy_score : $followup->energy_score }}
                                            @endif
                                        </div>
                                        <p class="small mb-1 rf-wrap-anywhere" style="white-space: pre-line;">{{ $followup->body }}</p>
                                        <p class="rf-text-subtle mb-0" style="font-size: 0.72rem;">
                                            Jurnal dan skor asli tidak diubah.
                                        </p>
                                    </article>
                                @empty
                                    <p class="rf-text-muted small mb-0">Belum ada tindak lanjut untuk jurnal ini.</p>
                                @endforelse
                            </div>
                        </div>
                    </section>
                @endif
            </article>

            {{-- Sidebar Kanan --}}
            <aside class="col-12 col-xl-4">
                <div class="border-start-lg ps-lg-4 d-flex flex-column gap-4 min-w-0">
                    <section aria-labelledby="author-energy-heading">
                        <h2 id="author-energy-heading" class="h6 fw-bold mb-2">Energy Score Jurnal</h2>
                        <div class="rf-card p-4">
                            @if ($journalEntry->energy_score !== null)
                                <div class="d-flex align-items-center gap-3">
                                    <span class="rf-energy-badge">
                                        {{ $journalEntry->energy_score > 0 ? '+' . $journalEntry->energy_score : $journalEntry->energy_score }}
                                    </span>
                                    <span class="small rf-text-muted">Energi saat menulis jurnal ini.</span>
                                </div>
                            @else
                                <p class="rf-text-subtle small mb-0">Belum diisi</p>
                            @endif
                        </div>
                    </section>

                    @if ($isOwner)
                        {{-- AI Socratic Partner (Owner) --}}
                        <section aria-labelledby="ai-heading">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h2 id="ai-heading" class="h6 fw-bold mb-0">AI Socratic Partner</h2>
                                <a href="{{ route('journals.ai-interactions.index', $journalEntry) }}"
                                    class="small fw-semibold rf-text-olive text-decoration-none">
                                    Riwayat AI
                                </a>
                            </div>

                            <div class="d-flex flex-column gap-3 min-w-0">
                                @forelse ($socraticInteractions->take(2) as $interaction)
                                    <x-ai-interaction-dropdown :interaction="$interaction" :open="$loop->first" variant="compact" />
                                @empty
                                    <div class="rf-card rf-ai-card p-3 small rf-text-muted">
                                        Belum ada interaksi AI Socratic untuk jurnal ini.
                                    </div>
                                @endforelse

                                @if ($journalEntry->status !== 'archived')
                                    <form class="rf-card rf-ai-card p-3"
                                        action="{{ route('journals.ai-interactions.store', $journalEntry) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="socratic_form" value="1">
                                        <label class="rf-label" for="ai-question">Apa yang ingin kamu refleksikan?</label>
                                        <textarea id="ai-question" name="question" rows="2" maxlength="2000"
                                            placeholder="Tuliskan pertanyaanmu..." required
                                            class="form-control rf-input mb-2">{{ old('question') }}</textarea>
                                        @if (old('socratic_form'))
                                            @error('question')
                                                <div class="text-danger small mb-2">{{ $message }}</div>
                                            @enderror
                                        @endif
                                        <label class="d-flex align-items-start gap-2 small rf-text-muted mb-3"
                                            style="cursor: pointer;">
                                            <input type="checkbox" name="consent" value="1" required
                                                @checked(old('consent')) class="form-check-input mt-1">
                                            <span>Saya setuju isi jurnal dikirim ke AI untuk permintaan ini.</span>
                                        </label>
                                        @if (old('socratic_form'))
                                            @error('consent')
                                                <div class="text-danger small mb-2">{{ $message }}</div>
                                            @enderror
                                            @error('ai')
                                                <div class="text-danger small mb-2">{{ $message }}</div>
                                            @enderror
                                        @endif
                                        <button type="submit" class="rf-btn-primary w-100">Mulai Refleksi</button>
                                    </form>
                                @endif
                            </div>
                        </section>

                        {{-- Journal Recall Widget (Owner) --}}
                        @if ($journalEntry->recall_pending_at || $latestRecap)
                            <section class="rf-card p-4" aria-labelledby="recall-heading">
                                @if (old('recall_form') && $errors->has('ai'))
                                    <h2 id="recall-heading" class="h6 fw-bold mb-1">Ringkasan belum berhasil</h2>
                                    <p class="rf-text-muted small mb-3">
                                        Layanan belum merespons. Jurnal asli tetap aman dan tidak berubah.
                                    </p>
                                @elseif ($latestRecap && $isRecapOutdated)
                                    <h2 id="recall-heading" class="h6 fw-bold mb-1">Ringkasan perlu diperbarui</h2>
                                    <p class="rf-text-muted small mb-2">
                                        Jurnal diubah setelah ringkasan terakhir dibuat. Ringkasan sebelumnya mungkin tidak lagi sesuai.
                                    </p>
                                    <div class="rf-card-soft rf-ai-card p-3 small mb-3">
                                        <div class="rf-text-subtle mb-1">Ringkasan sebelumnya</div>
                                        <div class="rf-ai-content lh-base">{!! \App\Support\AiOutputFormatter::toSafeHtml($latestRecap->response) !!}</div>
                                    </div>
                                @elseif ($latestRecap)
                                    <h2 id="recall-heading" class="h6 fw-bold mb-1">Ringkasan Journal Recall</h2>
                                    <div class="rf-card-soft rf-ai-card p-3 small mb-3">
                                        <div class="rf-ai-content lh-base">{!! \App\Support\AiOutputFormatter::toSafeHtml($latestRecap->response) !!}</div>
                                    </div>
                                @else
                                    <h2 id="recall-heading" class="h6 fw-bold mb-1">Journal Recall</h2>
                                    <p class="rf-text-muted small mb-3">
                                        Terakhir dibuka {{ $journalEntry->last_owner_opened_at?->translatedFormat('d M Y') ?? '-' }}.
                                        Baca kembali dari sudut pandang hari ini.
                                    </p>
                                @endif

                                @if ($journalEntry->recall_pending_at)
                                    <form action="{{ route('journals.recall.summary', $journalEntry) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="recall_form" value="1">
                                        <label class="d-flex align-items-start gap-2 small rf-text-muted mb-3"
                                            style="cursor: pointer;">
                                            <input type="checkbox" name="consent" value="1" required
                                                @checked(old('consent')) class="form-check-input mt-1">
                                            <span>Saya menyetujui pengiriman jurnal ini ke AI untuk membuat ringkasan refleksi.</span>
                                        </label>
                                        @if (old('recall_form'))
                                            @error('consent')
                                                <div class="text-danger small mb-2">{{ $message }}</div>
                                            @enderror
                                        @endif
                                        <button type="submit" class="rf-btn-primary w-100">
                                            {{ old('recall_form') && $errors->has('ai') ? 'Coba Lagi' : ($isRecapOutdated ? 'Buat Ulang Ringkasan' : 'Buat Ringkasan') }}
                                        </button>
                                    </form>
                                @endif

                                <p class="rf-text-subtle text-center mb-0 mt-2" style="font-size: 0.72rem;">
                                    Opsional &middot; hanya untuk pemilik jurnal
                                </p>
                            </section>
                        @endif
                    @else
                        <section class="rf-card p-4" aria-labelledby="author-heading">
                            <h2 id="author-heading" class="h6 fw-bold mb-2">Tentang Penulis</h2>
                            <p class="rf-text-muted small mb-3">
                                {{ $journalEntry->user->name }} menulis refleksi ini sebagai bagian dari perjalanan jurnal hariannya.
                            </p>
                            <a href="{{ route('profil-penulis-guest', ['username' => $journalEntry->user->username]) }}"
                                class="rf-btn-outline-olive w-100">
                                Lihat Profil Publik
                            </a>
                        </section>
                    @endif
                </div>
            </aside>
        </div>
    </main>
@endsection

@push('scripts')
    <script>
        function toggleEditComment(id) {
            const form = document.getElementById('edit-comment-form-' + id);
            if (!form) return;
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
        }

        (function() {
            const energyInput = document.getElementById('followup-energy');
            const energyLabel = document.getElementById('followup-energy-label');
            const btns = document.querySelectorAll('[data-followup-score]');

            function refreshEnergyUI(val) {
                if (!energyLabel) return;
                if (val === '' || val === null) {
                    energyLabel.textContent = 'Opsional';
                } else {
                    const num = Number(val);
                    energyLabel.textContent = num > 0 ? `+${num} dipilih` : `${num} dipilih`;
                }
            }

            if (energyInput) {
                refreshEnergyUI(energyInput.value);
                btns.forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const score = btn.getAttribute('data-followup-score');
                        const same = energyInput.value === score;
                        energyInput.value = same ? '' : score;
                        btns.forEach((b) => b.classList.remove('active'));
                        if (!same) btn.classList.add('active');
                        refreshEnergyUI(energyInput.value);
                    });
                });
            }
        })();
    </script>
@endpush
