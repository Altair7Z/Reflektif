@php
    $hasReportErrors = $errors->hasAny(['reason', 'description', 'journal_entry_id', 'comment_id']);
    $reportReasons = [
        'Spam',
        'Pelecehan / ujaran kebencian',
        'Konten berbahaya',
        'Pelanggaran privasi',
        'Lainnya',
    ];
    $oldTargetType = old('comment_id') ? 'comment' : 'journal';
    $oldTargetId = old('comment_id') ?: old('journal_entry_id');
@endphp

@if (session('report_submitted'))
    <div id="report-success-banner" class="rf-alert-success mb-4" role="status">
        <p class="fw-bold mb-1">Laporan berhasil dikirim</p>
        <p class="rf-text-muted small mb-3">
            Terima kasih. Moderator akan meninjau laporan Anda. Anda tetap dapat menggunakan Public Garden.
        </p>
        <a href="{{ route('public-garden') }}" class="rf-btn-primary">
            Kembali ke Public Garden
        </a>
    </div>
@endif

{{-- Modal Form Laporkan (Jurnal atau Komentar) --}}
<div id="modal-laporkan" class="rf-modal-backdrop"
    style="{{ $hasReportErrors ? 'display: flex;' : 'display: none;' }}"
    role="dialog" aria-modal="true" aria-labelledby="modal-laporkan-title">
    <div class="rf-modal-dialog">
        <div class="d-flex align-items-start justify-content-between gap-3 border-bottom rf-border-divider pb-3">
            <div>
                <h2 id="modal-laporkan-title" class="h5 fw-bold mb-1">
                    {{ $oldTargetType === 'comment' ? 'Laporkan Komentar' : 'Laporkan Jurnal' }}
                </h2>
                <p class="rf-text-muted small mb-0">
                    Bantu menjaga ruang refleksi yang aman. Identitas pelapor tidak ditampilkan kepada terlapor.
                </p>
            </div>
            <button type="button" onclick="closeReportModal()" class="btn btn-sm border-0 fs-5 lh-1 rf-text-muted"
                aria-label="Tutup dialog laporan">&times;</button>
        </div>

        @if ($hasReportErrors)
            <div class="rf-alert-danger mt-3 small">
                <p class="fw-semibold mb-1">Laporan belum terkirim</p>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="form-laporkan" action="{{ route('reports.store') }}" method="POST" class="mt-3">
            @csrf
            <input type="hidden" name="journal_entry_id" id="report-journal-id"
                value="{{ $oldTargetType === 'journal' ? $oldTargetId : '' }}">
            <input type="hidden" name="comment_id" id="report-comment-id"
                value="{{ $oldTargetType === 'comment' ? $oldTargetId : '' }}">

            <div class="rf-card p-3 mb-3">
                <p id="report-target-title" class="fw-semibold small mb-1">Konten terpilih</p>
                <p id="report-target-meta" class="rf-text-muted small mb-0">Konten Public Garden</p>
            </div>

            <div class="mb-3">
                <span class="rf-label mb-2">Alasan laporan *</span>
                <div class="row g-2">
                    @foreach ($reportReasons as $reason)
                        <div class="col-12 col-sm-6">
                            <label class="rf-card d-flex align-items-center gap-2 px-3 py-2 small w-100"
                                style="cursor: pointer;">
                                <input type="radio" name="reason" value="{{ $reason }}"
                                    @checked(old('reason') === $reason) class="form-check-input m-0" required>
                                <span>{{ $reason }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mb-3">
                <label for="report-description" class="rf-label">
                    Deskripsi tambahan &middot; opsional
                </label>
                <textarea id="report-description" name="description" rows="3"
                    placeholder="Jelaskan bagian yang perlu ditinjau moderator..."
                    class="form-control rf-input">{{ old('description') }}</textarea>
            </div>

            <div class="d-flex justify-content-end gap-2 pt-2">
                <button type="button" onclick="closeReportModal()" class="rf-btn-secondary">
                    Batal
                </button>
                <button type="button" onclick="reviewReportModal()" class="rf-btn-primary">
                    Tinjau Laporan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Konfirmasi Langkah Kedua (laporan-confirmation) --}}
<div id="modal-laporkan-konfirmasi" class="rf-modal-backdrop" style="display: none; z-index: 1060;"
    role="dialog" aria-modal="true" aria-labelledby="modal-laporkan-konfirmasi-title">
    <div class="rf-modal-dialog" style="max-width: 28rem;">
        <h3 id="modal-laporkan-konfirmasi-title" class="h5 fw-bold mb-3">
            Kirim laporan ini?
        </h3>
        <div class="small mb-2">
            <p class="mb-1"><span class="rf-text-muted">Sasaran:</span> <span id="confirm-report-target" class="fw-semibold">-</span></p>
            <p class="mb-0"><span class="rf-text-muted">Alasan:</span> <span id="confirm-report-reason" class="fw-semibold">-</span></p>
        </div>
        <p class="rf-text-muted small mb-4">
            Moderator akan meninjau laporanmu. Konten tidak otomatis dihapus.
        </p>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" onclick="submitConfirmedReport()" class="rf-btn-primary">
                Ya, Kirim Laporan
            </button>
            <button type="button" onclick="backToReportForm()" class="rf-btn-secondary">
                Kembali
            </button>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            window.openReportModalFromBtn = function(btn) {
                if (!btn) return;
                window.openReportModal({
                    type: btn.getAttribute('data-report-type') || 'journal',
                    id: btn.getAttribute('data-report-id') || '',
                    title: btn.getAttribute('data-report-title') || 'Konten Public Garden',
                    meta: btn.getAttribute('data-report-meta') || '',
                });
            };

            window.openReportModal = function(payload) {
                const modal = document.getElementById('modal-laporkan');
                const confirmModal = document.getElementById('modal-laporkan-konfirmasi');
                if (!modal) return;

                const titleEl = document.getElementById('modal-laporkan-title');
                const targetTitleEl = document.getElementById('report-target-title');
                const targetMetaEl = document.getElementById('report-target-meta');
                const journalInput = document.getElementById('report-journal-id');
                const commentInput = document.getElementById('report-comment-id');

                if (payload.type === 'comment') {
                    titleEl.textContent = 'Laporkan Komentar';
                    journalInput.value = '';
                    commentInput.value = String(payload.id || '');
                } else {
                    titleEl.textContent = 'Laporkan Jurnal';
                    journalInput.value = String(payload.id || '');
                    commentInput.value = '';
                }

                targetTitleEl.textContent = payload.title || 'Konten Public Garden';
                targetMetaEl.textContent = payload.meta || '';
                if (confirmModal) confirmModal.style.display = 'none';
                modal.style.display = 'flex';
            };

            window.closeReportModal = function() {
                const modal = document.getElementById('modal-laporkan');
                const confirmModal = document.getElementById('modal-laporkan-konfirmasi');
                if (modal) modal.style.display = 'none';
                if (confirmModal) confirmModal.style.display = 'none';
            };

            window.reviewReportModal = function() {
                const form = document.getElementById('form-laporkan');
                const selectedReason = form ? form.querySelector('input[name="reason"]:checked') : null;
                if (!selectedReason) {
                    alert('Silakan pilih alasan laporan terlebih dahulu.');
                    return;
                }
                document.getElementById('confirm-report-target').textContent =
                    document.getElementById('report-target-title').textContent;
                document.getElementById('confirm-report-reason').textContent = selectedReason.value;
                document.getElementById('modal-laporkan').style.display = 'none';
                document.getElementById('modal-laporkan-konfirmasi').style.display = 'flex';
            };

            window.backToReportForm = function() {
                document.getElementById('modal-laporkan-konfirmasi').style.display = 'none';
                document.getElementById('modal-laporkan').style.display = 'flex';
            };

            window.submitConfirmedReport = function() {
                const form = document.getElementById('form-laporkan');
                if (form) form.submit();
            };
        </script>
    @endpush
@endonce
