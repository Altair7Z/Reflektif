<x-admin-layout title="Ruang Moderasi — Reflektif" activeMenu="reports">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Ruang Moderasi</h1>
        <p class="rf-text-muted small mb-0">
            Laporan yang ditugaskan kepada Anda dan laporan komunitas yang tersedia untuk ditinjau.
        </p>
    </header>

    <div class="d-flex flex-wrap gap-2 mb-4">
        <button type="button" class="rf-btn-primary mod-scope-btn" data-scope="">
            Semua Antrean
        </button>
        <button type="button" class="rf-btn-secondary mod-scope-btn" data-scope="mine">
            Ditugaskan kepada saya ({{ $queueCounts['mine'] ?? 0 }})
        </button>
        <button type="button" class="rf-btn-secondary mod-scope-btn" data-scope="available">
            Tersedia ({{ $queueCounts['available'] ?? 0 }})
        </button>
        <button type="button" class="rf-btn-secondary mod-scope-btn" data-scope="done">
            Selesai oleh saya ({{ $queueCounts['done'] ?? 0 }})
        </button>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-5">
            <div class="rf-card-soft p-3 h-100">
                <label for="mod-search" class="rf-label">Cari laporan</label>
                <input id="mod-search" type="search" placeholder="ID atau alasan laporan..." class="form-control rf-input">
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-4">
            <div class="rf-card-soft p-3 h-100">
                <label for="mod-target-type" class="rf-label">Jenis konten</label>
                <select id="mod-target-type" class="form-select rf-input">
                    <option value="">Semua jenis</option>
                    <option value="journal" @selected($activeTargetType === 'journal')>Jurnal</option>
                    <option value="comment" @selected($activeTargetType === 'comment')>Komentar</option>
                </select>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
            <div class="rf-card-soft p-3 h-100">
                <label for="mod-status" class="rf-label">Status</label>
                <select id="mod-status" class="form-select rf-input">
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
            <table id="moderator-reports-table" class="table rf-table w-100 mb-0">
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

    <p class="rf-text-muted small mb-0">
        Antrean tersedia: {{ $queueCounts['available'] ?? 0 }} laporan belum ditugaskan. Buka laporan untuk mengambil penugasan.
    </p>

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

                const table = $('#moderator-reports-table').DataTable({
                    processing: true,
                    serverSide: true,
                    searching: true,
                    lengthChange: false,
                    pageLength: 10,
                    order: [[0, 'asc']],
                    dom: 'rt<"d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3"ip>',
                    language: {
                        processing: 'Memuat ruang moderasi...',
                        emptyTable: 'Belum ada laporan di kategori ini.',
                        zeroRecords: 'Tidak ada laporan cocok.',
                        info: '_START_–_END_ dari _TOTAL_ laporan',
                        paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
                    },
                    ajax: {
                        url: @json(route('moderation.reports.index')),
                        data: function(d) {
                            d.scope = currentScope;
                            d.target_type = $('#mod-target-type').val();
                            d.status = $('#mod-status').val();
                        }
                    },
                    columns: [
                        {
                            data: 'id',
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
                            render: (data) => '<span class="rf-badge-neutral">' + (statusLabels[data] || esc(data)) + '</span>'
                        },
                        { data: 'moderator_name', name: 'moderator_name' },
                        {
                            data: 'id',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                const url = detailTemplate.replace('__ID__', encodeURIComponent(String(data)));
                                const label = row.assigned_moderator_id ? 'Tinjau' : 'Ambil &amp; Tinjau';
                                return '<a href="' + url + '" class="fw-semibold text-decoration-none rf-text-olive">' + label + '</a>';
                            }
                        }
                    ]
                });

                $('#mod-search').on('input', function() { table.search(this.value).draw(); });
                $('#mod-target-type, #mod-status').on('change', function() { table.ajax.reload(); });

                document.querySelectorAll('.mod-scope-btn').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        currentScope = btn.getAttribute('data-scope') || '';
                        document.querySelectorAll('.mod-scope-btn').forEach((b) => {
                            b.className = b === btn
                                ? 'rf-btn-primary mod-scope-btn'
                                : 'rf-btn-secondary mod-scope-btn';
                        });
                        table.ajax.reload();
                    });
                });
            })(jQuery);
        </script>
    @endpush
</x-admin-layout>
