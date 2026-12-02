<x-admin-layout title="Manajemen Pengguna — Reflektif" activeMenu="users">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Manajemen Pengguna</h1>
        <p class="rf-text-muted small mb-0">Kelola akses dan status akun, tanpa membuka jurnal pribadi.</p>
    </header>

    <div id="users-table-error" class="rf-alert-danger small mb-3" style="display: none;" role="alert">
        Gagal memuat data pengguna. Silakan muat ulang atau periksa koneksi Anda.
    </div>

    {{-- Filter Bar --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-5">
            <div class="rf-card-soft p-3 h-100">
                <label for="filter-user-search" class="rf-label">Cari pengguna</label>
                <input id="filter-user-search" type="search" placeholder="Nama atau email..."
                    class="form-control rf-input">
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
            <div class="rf-card-soft p-3 h-100">
                <label for="filter-account-status" class="rf-label">Status akun</label>
                <select id="filter-account-status" class="form-select rf-input">
                    <option value="">Semua status</option>
                    <option value="active" @selected($activeStatus === 'active')>Aktif</option>
                    <option value="restricted" @selected($activeStatus === 'restricted')>Dibatasi</option>
                    <option value="suspended" @selected($activeStatus === 'suspended')>Ditangguhkan</option>
                    <option value="banned" @selected($activeStatus === 'banned')>Diblokir</option>
                </select>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-4">
            <div class="rf-card-soft p-3 h-100">
                <label for="filter-user-role" class="rf-label">Peran</label>
                <select id="filter-user-role" class="form-select rf-input">
                    <option value="">Semua peran</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->name }}" @selected($activeRole === $role->name)>
                            {{ ucfirst($role->name) }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- DataTables Server-Side --}}
    <div class="rf-card p-3 p-md-4">
        <div class="table-responsive">
            <table id="admin-users-table" class="table rf-table w-100 mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama / Email</th>
                        <th>Peran</th>
                        <th>Status</th>
                        <th>Bergabung</th>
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
                const detailTemplate = @json(route('admin.users.show', ['user' => '__ID__']));
                const statusMap = {
                    active: 'Aktif',
                    restricted: 'Dibatasi',
                    suspended: 'Ditangguhkan',
                    banned: 'Diblokir'
                };

                function esc(val) {
                    const div = document.createElement('div');
                    div.textContent = val == null ? '' : String(val);
                    return div.innerHTML;
                }

                const table = $('#admin-users-table').DataTable({
                    processing: true,
                    serverSide: true,
                    searching: true,
                    lengthChange: false,
                    pageLength: 10,
                    order: [[4, 'desc']],
                    dom: 'rt<"d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3"ip>',
                    language: {
                        processing: 'Memuat data pengguna...',
                        emptyTable: 'Tidak ada pengguna yang sesuai dengan filter.',
                        zeroRecords: 'Tidak ada pengguna yang cocok.',
                        info: '_START_–_END_ dari _TOTAL_ pengguna',
                        infoEmpty: '0 pengguna',
                        paginate: {
                            previous: 'Sebelumnya',
                            next: 'Berikutnya'
                        }
                    },
                    ajax: {
                        url: @json(route('admin.users.index')),
                        data: function(d) {
                            d.account_status = $('#filter-account-status').val();
                            d.role = $('#filter-user-role').val();
                        },
                        error: function() {
                            $('#users-table-error').show();
                        }
                    },
                    columns: [
                        {
                            data: 'id',
                            name: 'id',
                            render: function(data) {
                                return '#U-' + String(data).padStart(4, '0');
                            }
                        },
                        {
                            data: 'name',
                            name: 'name',
                            render: function(data, type, row) {
                                return '<div class="fw-semibold">' + data + '</div>' +
                                    '<div class="rf-text-muted small">' + (row.email || '') + '</div>';
                            }
                        },
                        {
                            data: 'roles_list',
                            name: 'roles_list',
                            orderable: false,
                            render: function(data) {
                                return data ? esc(data) : '<span class="rf-text-muted">Belum ada</span>';
                            }
                        },
                        {
                            data: 'account_status',
                            name: 'account_status',
                            render: function(data) {
                                const label = statusMap[data] || esc(data);
                                const cls = data === 'active'
                                    ? 'rf-badge-olive'
                                    : (data === 'banned' ? 'rf-badge-danger' : 'rf-badge-neutral');
                                return '<span class="' + cls + '">' + label + '</span>';
                            }
                        },
                        {
                            data: 'created_at',
                            name: 'created_at',
                            render: function(data) {
                                if (!data) return '-';
                                const dt = new Date(data);
                                return isNaN(dt.getTime()) ? esc(data) : dt.toLocaleDateString('id-ID', {
                                    day: '2-digit',
                                    month: 'short',
                                    year: 'numeric'
                                });
                            }
                        },
                        {
                            data: 'id',
                            orderable: false,
                            searchable: false,
                            render: function(data) {
                                const url = detailTemplate.replace('__ID__', encodeURIComponent(String(data)));
                                return '<a href="' + url + '" class="fw-semibold text-decoration-none rf-text-olive">Lihat Detail</a>';
                            }
                        }
                    ]
                });

                $('#filter-user-search').on('input', function() {
                    table.search(this.value).draw();
                });
                $('#filter-account-status, #filter-user-role').on('change', function() {
                    $('#users-table-error').hide();
                    table.ajax.reload();
                });
            })(jQuery);
        </script>
    @endpush
</x-admin-layout>
