<x-admin-layout title="Master Tags — Reflektif" activeMenu="tags">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Master &amp; Moderasi Tags</h1>
        <p class="rf-text-muted small mb-0">Kelola tag bawaan dan pantau tag yang ditulis pengguna; nonaktifkan tag yang melanggar aturan komunitas.</p>
    </header>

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

    <form action="{{ route('admin.tags.index') }}" method="GET" class="row g-3 mb-4">
        <div class="col-12 col-md-5">
            <div class="rf-card-soft p-3 h-100">
                <label for="tag-search" class="rf-label">Cari tag</label>
                <input id="tag-search" name="q" type="search" value="{{ $searchTerm ?? '' }}"
                    placeholder="Nama tag..." class="form-control rf-input">
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-4">
            <div class="rf-card-soft p-3 h-100">
                <label for="tag-status" class="rf-label">Status</label>
                <select id="tag-status" name="status" class="form-select rf-input" onchange="this.form.submit()">
                    <option value="">Semua status</option>
                    <option value="active" @selected($activeStatus === 'active')>Aktif</option>
                    <option value="inactive" @selected($activeStatus === 'inactive')>Nonaktif</option>
                </select>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-3 d-flex align-items-end">
            <button type="submit" class="rf-btn-secondary w-100 py-2.5">Terapkan Filter</button>
        </div>
    </form>

    <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <a href="{{ route('admin.tags.create') }}" class="rf-btn-primary">Tambah Tag</a>
        <span class="rf-text-muted small">
            {{ $tagCounts['total'] ?? $tags->total() }} tag
            &middot; {{ $tagCounts['active'] ?? 0 }} aktif
            &middot; {{ $tagCounts['inactive'] ?? 0 }} nonaktif
        </span>
    </div>

    <div class="rf-card p-3 p-md-4 mb-3">
        <div class="table-responsive">
            <table class="table rf-table w-100 mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama tag</th>
                        <th>Pratinjau Slug</th>
                        <th>Status</th>
                        <th>Dipakai</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tags as $tag)
                        <tr>
                            <td class="small rf-text-muted">#T-{{ str_pad((string) $tag->id, 3, '0', STR_PAD_LEFT) }}</td>
                            <td class="small fw-semibold">{{ $tag->name }}</td>
                            <td class="small rf-text-muted">{{ \Illuminate\Support\Str::slug($tag->name) }}</td>
                            <td>
                                <span class="{{ $tag->is_active ? 'rf-badge-olive' : 'rf-badge-neutral' }}">
                                    {{ $tag->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="small rf-text-muted">{{ $tag->journal_entries_count }} jurnal</td>
                            <td class="small">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <a href="{{ route('admin.tags.edit', $tag) }}"
                                        class="fw-semibold rf-text-olive text-decoration-none">
                                        Edit
                                    </a>

                                    @if ($tag->is_active)
                                        <span class="rf-text-subtle">&middot;</span>
                                        <form id="deactivate-tag-{{ $tag->id }}"
                                            action="{{ route('admin.tags.deactivate', $tag) }}" method="POST"
                                            class="d-inline m-0">
                                            @csrf
                                            @method('PATCH')
                                            <button type="button"
                                                class="btn btn-link p-0 small text-decoration-none text-dark"
                                                data-confirm-form="deactivate-tag-{{ $tag->id }}"
                                                data-modal-title="Nonaktifkan tag?"
                                                data-modal-description="Tag #{{ $tag->name }} tidak akan muncul pada pilihan jurnal baru, sementara jurnal lama tetap menyimpannya."
                                                data-confirm-label="Nonaktifkan Tag">
                                                Nonaktifkan
                                            </button>
                                        </form>
                                    @else
                                        <span class="rf-text-subtle">&middot;</span>
                                        <form action="{{ route('admin.tags.update', $tag) }}" method="POST"
                                            class="d-inline m-0">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="1">
                                            <button type="submit"
                                                class="btn btn-link p-0 small text-decoration-none rf-text-olive fw-semibold">
                                                Aktifkan
                                            </button>
                                        </form>

                                        @if ($tag->journal_entries_count === 0)
                                            <span class="rf-text-subtle">&middot;</span>
                                            <form id="purge-tag-{{ $tag->id }}"
                                                action="{{ route('admin.tags.purge', $tag) }}" method="POST"
                                                class="d-inline m-0">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button"
                                                    class="btn btn-link p-0 small text-decoration-none text-danger"
                                                    data-confirm-form="purge-tag-{{ $tag->id }}"
                                                    data-confirm-danger="1"
                                                    data-modal-title="Hapus tag nonaktif?"
                                                    data-modal-description="Tag #{{ $tag->name }} belum pernah dipakai jurnal dan akan dihapus permanen."
                                                    data-confirm-label="Ya, Hapus Tag">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 rf-text-muted small">
                                Belum ada tag yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($tags->hasPages())
        <div class="mt-3">{{ $tags->links() }}</div>
    @endif

    <x-confirm-modal />
</x-admin-layout>
