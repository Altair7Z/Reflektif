<x-admin-layout title="Antrean Laporan — Reflektif" activeMenu="reports">
    <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">Antrean Laporan</h1>
            <p class="rf-text-muted small mb-0">Tinjau laporan secara adil dan sesuai konteks.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('moderation.reports.index', ['target_type' => 'comment']) }}" class="rf-btn-secondary">
                Filter Komentar
            </a>
            <a href="{{ route('moderation.actions.index') }}" class="rf-btn-outline-olive">
                Log Audit Moderasi
            </a>
        </div>
    </header>

    <div class="d-flex flex-wrap gap-2 mb-4">
        <button type="button" class="rf-btn-secondary report-scope-btn active" data-scope="">
            Semua
        </button>
        <button type="button" class="rf-btn-secondary report-scope-btn" data-scope="pending">
            Tertunda ({{ $queueCounts['pending'] ?? 0 }})
        </button>
        <button type="button" class="rf-btn-secondary report-scope-btn" data-scope="assigned">
            Ditugaskan ({{ $queueCounts['assigned'] ?? 0 }})
        </button>
        <button type="button" class="rf-btn-secondary report-scope-btn" data-scope="done">
            Selesai ({{ $queueCounts['done'] ?? 0 }})
        </button>
    </div>

    <div id="reports-table-error" class="rf-alert-danger small mb-3" style="display: none;" role="alert">
        Gagal memuat antrean laporan.
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-5">
            <div class="rf-card-soft p-3 h-100">
                <label for="report-search" class="rf-label">Cari laporan</label>
                <input id="report-search" type="search" placeholder="ID, pelapor, atau judul konten..."
                    class="form-control rf-input">
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-4">
            <div class="rf-card-soft p-3 h-100">
                <label for="report-target-type" class="rf-label">Jenis konten</label>
                <select id="report-target-type" class="form-select rf-input">
                    <option value="">Semua jenis</option>
                    <option value="journal" @selected($activeTargetType === 'journal')>Jurnal</option>
                    <option value="comment" @selected($activeTargetType === 'comment')>Komentar</option>
                </select>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
            <div class="rf-card-soft p-3 h-100">
                <label for="report-status-filter" class="rf-label">Status</label>
                <select id="report-status-filter" class="form-select rf-input">
                    <option value="">Semua status</option>
                    <option value="pending" @selected($activeStatus === 'pending')>Menunggu</option>
                    <option value="in_review" @selected($activeStatus === 'in_review')>Ditinjau</option>
                    <option value="resolved" @selected($activeStatus === 'resolved')>Selesai</option>
                    <option value="rejected" @selected($activeStatus === 'rejected')>Ditolak</option>
                </select>
            </div>
        </div>
    </div>

    <div class="rf-card p-3 p-md-4 mb-3">
        <div class="table-responsive">
            <table id="admin-reports-table" class="table rf-table w-100 mb-0">
                <thead>
                    <tr>
                        <th>ID / Waktu</th>
                        <th>Konten</th>
                        <th>Alasan</th>
                        <th>Status</th>
                        <th>Moderator</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    <p class="rf-text-subtle small mb-0">Jurnal pribadi tidak muncul dalam antrean laporan.</p>

    @push('scripts')
        <script>
            (function($) {
                const detailTemplate = @json(route('moderation.reports.show', ['contentReport' => '__ID__']));
                const statusLabels = {
                    pending: 'Menunggu',
                    in_review: 'Ditinjau',
                    resolved: 'Selesai',
                    rejected: 'Ditolak'
                };
                let currentScope = @json($activeScope ?? '');

                function esc(val) {
                    const div = document.createElement('div');
                    div.textContent = val == null ? '' : String(val);
                    return div.innerHTML;
                }

                const table = $('#admin-reports-table').DataTable({
                    processing: true,
                    serverSide: true,
                    searching: true,
                    lengthChange: false,
                    pageLength: 10,
                    order: [[0, 'asc']],
                    dom: 'rt<"d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3"ip>',
                    language: {
                        processing: 'Memuat antrean laporan...',
                        emptyTable: 'Tidak ada laporan di antrean.',
                        zeroRecords: 'Tidak ada laporan yang cocok.',
                        info: '_START_–_END_ dari _TOTAL_ laporan',
                        infoEmpty: '0 laporan',
                        paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
                    },
                    ajax: {
                        url: @json(route('moderation.reports.index')),
                        data: function(d) {
                            d.target_type = $('#report-target-type').val();
                            d.status = currentScope === 'pending' ? 'pending' : $('#report-status-filter').val();
                            if (currentScope === 'assigned' || currentScope === 'done') {
                                d.scope = currentScope;
                            }
                        },
                        error: function() {
                            $('#reports-table-error').show();
                        }
                    },
                    columns: [
                        {
                            data: 'id',
                            name: 'id',
                            render: function(data, type, row) {
                                const dt = row.created_at ? new Date(row.created_at) : null;
                                const timeStr = dt && !isNaN(dt.getTime()) ? dt.toLocaleDateString('id-ID', {
                                    day: '2-digit', month: 'short'
                                }) : '-';
                                return '<div class="fw-semibold">#R-' + String(data).padStart(4, '0') + '</div>' +
                                    '<div class="rf-text-muted small">' + esc(timeStr) + '</div>';
                            }
                        },
                        {
                            data: 'target_summary',
                            name: 'target_summary',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                const typeLabel = row.target_type === 'journal' ? 'Jurnal' : 'Komentar';
                                return '<div class="small rf-text-muted">' + typeLabel + '</div>' +
                                    '<div class="fw-medium">' + data + '</div>';
                            }
                        },
                        { data: 'reason', name: 'reason' },
                        {
                            data: 'status',
                            name: 'status',
                            render: function(data) {
                                const cls = data === 'resolved'
                                    ? 'rf-badge-olive'
                                    : (data === 'rejected' ? 'rf-badge-neutral' : 'rf-badge-danger');
                                return '<span class="' + cls + '">' + (statusLabels[data] || esc(data)) + '</span>';
                            }
                        },
                        { data: 'moderator_name', name: 'moderator_name' },
                        {
                            data: 'id',
                            orderable: false,
                            searchable: false,
                            render: function(data) {
                                const url = detailTemplate.replace('__ID__', encodeURIComponent(String(data)));
                                return '<a href="' + url + '" class="fw-semibold text-decoration-none rf-text-olive">Tinjau</a>';
                            }
                        }
                    ]
                });

                $('#report-search').on('input', function() { table.search(this.value).draw(); });
                $('#report-target-type, #report-status-filter').on('change', function() {
                    $('#reports-table-error').hide();
                    table.ajax.reload();
                });

                document.querySelectorAll('.report-scope-btn').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        currentScope = btn.getAttribute('data-scope') || '';
                        document.querySelectorAll('.report-scope-btn').forEach((b) => {
                            b.className = b === btn
                                ? 'rf-btn-primary report-scope-btn active'
                                : 'rf-btn-secondary report-scope-btn';
                        });
                        table.ajax.reload();
                    });
                });
            })(jQuery);
        </script>
    @endpush
</x-admin-layout>
