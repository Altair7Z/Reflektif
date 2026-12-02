<x-admin-layout title="Laporan Komentar Komunitas — Reflektif" activeMenu="reports">
    <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">Antrean Laporan Komentar</h1>
            <p class="rf-text-muted small mb-0">Tinjau laporan komentar komunitas secara adil dan sesuai konteks.</p>
        </div>
        <a href="{{ route('moderation.reports.index') }}" class="rf-btn-secondary">Lihat Semua Laporan</a>
    </header>

    <div class="rf-card p-3 p-md-4 mb-3">
        <div class="table-responsive">
            <table id="admin-comment-reports-table" class="table rf-table w-100 mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Cuplikan Komentar</th>
                        <th>Alasan</th>
                        <th>Pelapor</th>
                        <th>Status</th>
                        <th>Moderator</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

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

                $('#admin-comment-reports-table').DataTable({
                    processing: true,
                    serverSide: true,
                    searching: true,
                    pageLength: 10,
                    order: [[0, 'asc']],
                    language: {
                        processing: 'Memuat laporan komentar...',
                        emptyTable: 'Tidak ada laporan komentar.',
                        info: '_START_–_END_ dari _TOTAL_ laporan komentar',
                        paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
                    },
                    ajax: {
                        url: @json(route('moderation.reports.index')),
                        data: function(d) {
                            d.target_type = 'comment';
                        }
                    },
                    columns: [
                        {
                            data: 'id',
                            render: (data) => '#R-' + String(data).padStart(4, '0')
                        },
                        { data: 'target_summary', orderable: false, searchable: false },
                        { data: 'reason', name: 'reason' },
                        { data: 'reporter_name', name: 'reporter_name' },
                        {
                            data: 'status',
                            render: (data) => '<span class="rf-badge-neutral">' + (statusLabels[data] || data) + '</span>'
                        },
                        { data: 'moderator_name', name: 'moderator_name' },
                        {
                            data: 'id',
                            orderable: false,
                            searchable: false,
                            render: (data) => '<a href="' + detailTemplate.replace('__ID__', encodeURIComponent(String(data))) +
                                '" class="fw-semibold text-decoration-none rf-text-olive">Tinjau</a>'
                        }
                    ]
                });
            })(jQuery);
        </script>
    @endpush
</x-admin-layout>
