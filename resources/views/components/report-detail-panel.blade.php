@props([
    'report',
    'moderators' => collect(),
    'isAdmin' => false,
])

@php
    $isJournal = $report->journal_entry_id !== null && $report->journalEntry !== null;
    $targetAuthor = $isJournal ? $report->journalEntry->user : $report->comment?->user;
    $targetStatus = $isJournal ? $report->journalEntry->moderation_status : ($report->comment?->moderation_status ?? 'visible');
    $isTerminal = in_array($report->status, ['resolved', 'rejected'], true);
    $statusText = match ($report->status) {
        'pending' => 'Menunggu ditinjau',
        'in_review' => 'Ditugaskan / Ditinjau',
        'resolved' => 'Selesai',
        'rejected' => 'Ditolak',
        default => ucfirst($report->status),
    };
    $defaultExpiry = now()->addDays(7);
@endphp

@if (session('success'))
    <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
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

<div class="row g-4">
    {{-- Kolom Konten Laporan & Riwayat --}}
    <div class="col-12 col-xl-8">
        <section class="rf-card-soft p-4 mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h5 fw-bold mb-0">
                    @if ($isJournal)
                        Jurnal dilaporkan &middot; {{ $report->journalEntry->title }}
                    @else
                        Komentar komunitas &middot; #C-{{ str_pad((string) $report->comment_id, 4, '0', STR_PAD_LEFT) }}
                    @endif
                </h2>
                <span class="rf-badge-olive">
                    {{ $statusText }} &middot; {{ $targetStatus === 'hidden' ? 'Konten disembunyikan' : 'Konten terlihat' }}
                </span>
            </div>

            <p class="small rf-text-muted mb-3">
                Oleh {{ $targetAuthor?->name ?? 'Penulis' }} ({{ '@' . ($targetAuthor?->username ?? '-') }})
                &middot; Dilaporkan pada {{ $report->created_at?->translatedFormat('d M Y, H.i') }}
            </p>

            <div class="rf-card p-3 mb-3">
                @if ($isJournal)
                    <p class="small lh-base mb-0" style="white-space: pre-line;">{{ \App\Support\JournalContent::excerpt($report->journalEntry->content_encrypted, 450) }}</p>
                @elseif ($report->comment)
                    <p class="small lh-base mb-0" style="white-space: pre-line;">&ldquo;{{ $report->comment->body }}&rdquo;</p>
                @endif
            </div>

            <p class="rf-text-subtle small mb-3">
                Laporan masih perlu diverifikasi. Jangan menyimpulkan pelanggaran hanya dari alasan yang dipilih pelapor.
            </p>

            @if ($isJournal && $report->journalEntry->status === 'published' && $targetStatus === 'visible')
                <a href="{{ route('public-garden.show', $report->journalEntry) }}" target="_blank" rel="noopener"
                    class="rf-btn-secondary">
                    Buka Jurnal Publik
                </a>
            @elseif (! $isJournal && $report->comment?->journal_entry_id)
                <a href="{{ route('public-garden.show', $report->comment->journal_entry_id) }}" target="_blank"
                    rel="noopener" class="rf-btn-secondary">
                    Lihat Konteks Komentar
                </a>
            @endif
        </section>

        {{-- Riwayat Tindakan --}}
        <section class="rf-card-soft p-4">
            <h2 class="h6 fw-bold mb-3">Riwayat tindakan</h2>
            <p class="small rf-text-muted mb-2">
                {{ $report->created_at?->translatedFormat('d M · H.i') }} &middot;
                Laporan diterima dari {{ $report->reporter?->username ?? 'pengguna' }}
            </p>
            @if ($report->assignedModerator)
                <p class="small rf-text-muted mb-2">
                    Moderator ditugaskan: <strong>{{ $report->assignedModerator->name }}</strong>
                </p>
            @endif

            @forelse ($report->moderationActions as $action)
                <div class="border-top rf-border-divider pt-2 mt-2 small">
                    <span class="fw-semibold">{{ $action->created_at?->translatedFormat('d M · H.i') }}</span>
                    &middot; {{ $action->actor?->name ?? 'Pelaku tidak tersedia' }}
                    &middot;
                    <span class="rf-badge-neutral">
                        {{ match ($action->action_type) {
                            'hide_content' => 'Sembunyikan konten',
                            'restore_content' => 'Pulihkan konten',
                            'warn_user' => 'Peringatan dikirim',
                            'restrict_user' => 'Akun dibatasi',
                            'suspend_user' => 'Akun ditangguhkan',
                            'ban_user' => 'Akun diblokir permanen',
                            default => $action->action_type,
                        } }}
                    </span>
                    @if ($action->notes)
                        <div class="rf-text-muted mt-1">{{ $action->notes }}</div>
                    @endif
                </div>
            @empty
                <p class="small rf-text-muted mt-2 mb-0">Belum ada tindakan moderasi tercatat pada laporan ini.</p>
            @endforelse

            <p class="rf-text-subtle small mt-3 mb-0">
                Hanya konteks yang dilaporkan ditampilkan. Jurnal pribadi pengguna tidak dapat diakses.
            </p>
        </section>
    </div>

    {{-- Kolom Aksi Penugasan & Moderasi Kanan --}}
    <aside class="col-12 col-xl-4">
        <div class="d-flex flex-column gap-4">
            {{-- Alasan & Penugasan Moderator --}}
            <section class="rf-card-soft p-4">
                <h2 class="h6 fw-bold mb-1">Alasan: {{ $report->reason }}</h2>
                <p class="rf-text-muted small mb-3">
                    {{ $report->description ?: 'Pelapor tidak menyertakan deskripsi tambahan.' }}
                </p>

                @if ($isAdmin)
                    @if (! $isTerminal)
                        <form action="{{ route('moderation.reports.assign', $report) }}" method="POST" class="mb-2">
                            @csrf
                            @method('PATCH')
                            <label for="assigned_moderator_id" class="rf-label">Moderator</label>
                            <select id="assigned_moderator_id" name="assigned_moderator_id"
                                class="form-select rf-input mb-2" required>
                                <option value="">Pilih moderator</option>
                                @foreach ($moderators as $mod)
                                    <option value="{{ $mod->id }}"
                                        @selected((int) $report->assigned_moderator_id === (int) $mod->id)>
                                        {{ $mod->name }} ({{ '@' . $mod->username }})
                                    </option>
                                @endforeach
                            </select>
                            <button type="submit" class="rf-btn-secondary w-100">Tugaskan Moderator</button>
                        </form>

                        @if ($report->assigned_moderator_id !== null)
                            <form action="{{ route('moderation.reports.unassign', $report) }}" method="POST" class="m-0">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="rf-btn-outline-olive w-100">Lepas Penugasan</button>
                            </form>
                        @endif
                    @else
                        <div class="rf-card p-3 small">
                            <span class="rf-text-muted">Moderator:</span>
                            <strong>{{ $report->assignedModerator?->name ?? 'Belum ditugaskan' }}</strong>
                        </div>
                    @endif
                @else
                    <div class="rf-card p-3 mb-3 small">
                        <div class="rf-text-muted mb-1">Moderator</div>
                        <strong>
                            @if ($report->assignedModerator)
                                {{ $report->assignedModerator->name }}
                                @if ($report->assigned_moderator_id === auth()->id())
                                    &middot; kamu
                                @endif
                            @else
                                Belum ditugaskan
                            @endif
                        </strong>
                    </div>

                    @if (! $isTerminal)
                        @if ($report->assigned_moderator_id === null)
                            <form action="{{ route('moderation.reports.assign', $report) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="rf-btn-primary w-100">Ambil Laporan</button>
                            </form>
                        @elseif ($report->assigned_moderator_id === auth()->id())
                            <form action="{{ route('moderation.reports.unassign', $report) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="rf-btn-secondary w-100">Lepas Penugasan</button>
                            </form>
                        @endif
                    @endif
                @endif
            </section>

            {{-- Status Laporan --}}
            @if (! $isTerminal && ($isAdmin || $report->assigned_moderator_id === auth()->id()))
                <section class="rf-card-soft p-4">
                    <h2 class="h6 fw-bold mb-3">Alur Status Laporan</h2>
                    <div class="d-flex flex-wrap gap-2">
                        @if ($report->status === 'pending')
                            <form action="{{ route('moderation.reports.update-status', $report) }}" method="POST" class="flex-fill">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="in_review">
                                <button type="submit" class="rf-btn-primary w-100">Mulai Tinjau</button>
                            </form>
                        @endif

                        @if ($report->status === 'in_review')
                            <form action="{{ route('moderation.reports.update-status', $report) }}" method="POST" class="flex-fill">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="resolved">
                                <button type="submit" class="rf-btn-primary w-100">Tandai Selesai</button>
                            </form>
                            <form action="{{ route('moderation.reports.update-status', $report) }}" method="POST" class="flex-fill">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="rejected">
                                <button type="submit" class="rf-btn-secondary w-100">Tolak Laporan</button>
                            </form>
                        @endif
                    </div>
                </section>
            @endif

            {{-- Tindakan Moderasi Konten & Akun --}}
            @if ($isAdmin || $report->assigned_moderator_id === auth()->id())
                <section class="rf-card-soft p-4">
                    <h2 class="h6 fw-bold mb-3">Tindakan moderasi</h2>

                    {{-- Aksi Konten: Sembunyikan atau Pulihkan --}}
                    <form id="content-moderation-form" action="{{ route('moderation.actions.store') }}" method="POST"
                        class="mb-4 pb-3 border-bottom rf-border-divider">
                        @csrf
                        <input type="hidden" name="report_id" value="{{ $report->id }}">
                        @if ($isJournal)
                            <input type="hidden" name="journal_entry_id" value="{{ $report->journal_entry_id }}">
                        @elseif ($report->comment_id)
                            <input type="hidden" name="comment_id" value="{{ $report->comment_id }}">
                        @endif
                        <input id="content-action-type" type="hidden" name="action_type"
                            value="{{ $targetStatus === 'hidden' ? 'restore_content' : 'hide_content' }}">

                        <div class="mb-2">
                            <label for="content-action-notes" class="rf-label">Catatan moderasi konten *</label>
                            <textarea id="content-action-notes" name="notes" rows="2" required
                                placeholder="Tuliskan dasar tindakan konten..." class="form-control rf-input"></textarea>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            @if ($targetStatus !== 'hidden')
                                <button type="button" class="rf-btn-secondary flex-fill"
                                    data-confirm-form="content-moderation-form"
                                    data-action-input="content-action-type"
                                    data-action-value="hide_content"
                                    data-modal-title="Sembunyikan konten ini?"
                                    data-modal-description="Konten yang dilaporkan akan disembunyikan dari tampilan publik/komunitas. Tindakan dicatat pada riwayat moderasi."
                                    data-confirm-label="Ya, Sembunyikan">
                                    Sembunyikan
                                </button>
                                <button type="button" class="rf-btn-secondary flex-fill opacity-50" disabled>
                                    Pulihkan
                                </button>
                            @else
                                <button type="button" class="rf-btn-secondary flex-fill opacity-50" disabled>
                                    Disembunyikan
                                </button>
                                <button type="button" class="rf-btn-primary flex-fill"
                                    data-confirm-form="content-moderation-form"
                                    data-action-input="content-action-type"
                                    data-action-value="restore_content"
                                    data-modal-title="Pulihkan konten ini?"
                                    data-modal-description="Konten akan kembali terlihat di komunitas. Riwayat penyembunyian tetap tersimpan."
                                    data-confirm-label="Ya, Pulihkan Konten">
                                    Pulihkan Konten
                                </button>
                            @endif
                        </div>
                    </form>

                    {{-- Aksi Sanksi Pengguna --}}
                    @if ($targetAuthor && $targetAuthor->id !== auth()->id() && ! $isTerminal)
                        <form id="report-user-action-form" action="{{ route('moderation.actions.store') }}" method="POST">
                            @csrf
                            <input type="hidden" name="report_id" value="{{ $report->id }}">
                            <input type="hidden" name="target_user_id" value="{{ $targetAuthor->id }}">
                            <input id="report-user-expiry" type="hidden" name="expires_at"
                                value="{{ $defaultExpiry->format('Y-m-d\TH:i') }}" disabled>

                            <div class="mb-2">
                                <label for="report-user-decision" class="rf-label">Keputusan terhadap penulis</label>
                                <select id="report-user-decision" name="action_type" class="form-select rf-input">
                                    <option value="warn_user">Peringatkan pengguna</option>
                                    <option value="restrict_user">Batasi akun</option>
                                    <option value="suspend_user">Tangguhkan 7 hari</option>
                                    <option value="ban_user">Blokir permanen</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="report-user-notes" class="rf-label">Alasan keputusan *</label>
                                <textarea id="report-user-notes" name="notes" rows="2" required
                                    placeholder="Tuliskan dasar tindakan terhadap penulis..."
                                    class="form-control rf-input"></textarea>
                            </div>

                            <button type="button" id="btn-review-user-action" class="rf-btn-primary w-100"
                                data-confirm-form="report-user-action-form"
                                data-modal-title="Terapkan tindakan terhadap {{ $targetAuthor->name }}?"
                                data-modal-description="Perubahan penting memerlukan konfirmasi dan dicatat dalam riwayat moderasi permanen."
                                data-confirm-label="Ya, Terapkan Tindakan">
                                Tinjau Tindakan
                            </button>
                            <p class="rf-text-subtle small mt-2 mb-0">
                                Perubahan penting memerlukan konfirmasi dan dicatat dalam riwayat.
                            </p>
                        </form>
                    @endif
                </section>
            @endif
        </div>
    </aside>
</div>

<x-confirm-modal />

@push('scripts')
    <script>
        (function() {
            const decisionSelect = document.getElementById('report-user-decision');
            const expiryInput = document.getElementById('report-user-expiry');
            const reviewBtn = document.getElementById('btn-review-user-action');

            function syncExpiryField() {
                if (!decisionSelect || !expiryInput) return;
                expiryInput.disabled = decisionSelect.value !== 'suspend_user';
                if (reviewBtn) {
                    const labels = {
                        warn_user: 'Kirim peringatan ke penulis?',
                        restrict_user: 'Batasi akun penulis?',
                        suspend_user: 'Tangguhkan akun penulis selama 7 hari?',
                        ban_user: 'Blokir permanen akun penulis?'
                    };
                    reviewBtn.setAttribute('data-modal-title', labels[decisionSelect.value] || 'Terapkan tindakan?');
                    reviewBtn.setAttribute('data-confirm-danger', decisionSelect.value === 'ban_user' ? '1' : '0');
                }
            }

            if (decisionSelect) {
                syncExpiryField();
                decisionSelect.addEventListener('change', syncExpiryField);
            }
        })();
    </script>
@endpush
