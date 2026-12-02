<x-admin-layout title="Master Reflection Prompts — Reflektif" activeMenu="prompts">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Master Reflection Prompts</h1>
        <p class="rf-text-muted small mb-0">Kelola pertanyaan opsional untuk refleksi terpandu.</p>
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

    <form action="{{ route('admin.prompts.index') }}" method="GET" class="row g-3 mb-4">
        <div class="col-12 col-md-5">
            <div class="rf-card-soft p-3 h-100">
                <label for="prompt-search" class="rf-label">Cari prompt</label>
                <input id="prompt-search" name="q" type="search" value="{{ $searchTerm ?? '' }}"
                    placeholder="Judul atau topik..." class="form-control rf-input">
            </div>
        </div>
        <div class="col-12 col-sm-6 col-md-4">
            <div class="rf-card-soft p-3 h-100">
                <label for="prompt-status" class="rf-label">Status</label>
                <select id="prompt-status" name="status" class="form-select rf-input" onchange="this.form.submit()">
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
        <a href="{{ route('admin.prompts.create') }}" class="rf-btn-primary">Tambah Prompt</a>
        <span class="rf-text-muted small">
            {{ $promptCounts['total'] ?? $prompts->total() }} prompt
            &middot; {{ $promptCounts['active'] ?? 0 }} aktif
            &middot; {{ $promptCounts['inactive'] ?? 0 }} nonaktif
        </span>
    </div>

    <div class="rf-card p-3 p-md-4 mb-3">
        <div class="table-responsive">
            <table class="table rf-table w-100 mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Judul prompt</th>
                        <th>Topik</th>
                        <th>Status</th>
                        <th>Dipakai</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($prompts as $prompt)
                        <tr>
                            <td class="small rf-text-muted">#P-{{ str_pad((string) $prompt->id, 3, '0', STR_PAD_LEFT) }}</td>
                            <td>
                                <div class="fw-semibold small">{{ $prompt->title }}</div>
                                <div class="rf-text-subtle small">{{ \Illuminate\Support\Str::limit($prompt->question, 80) }}</div>
                            </td>
                            <td class="small text-capitalize">{{ $prompt->topic }}</td>
                            <td>
                                <span class="{{ $prompt->is_active ? 'rf-badge-olive' : 'rf-badge-neutral' }}">
                                    {{ $prompt->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="small rf-text-muted">{{ $prompt->journal_entries_count }} jurnal</td>
                            <td class="small">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <a href="{{ route('admin.prompts.edit', $prompt) }}"
                                        class="fw-semibold rf-text-olive text-decoration-none">
                                        Edit
                                    </a>

                                    @if ($prompt->is_active)
                                        <span class="rf-text-subtle">&middot;</span>
                                        <form id="deactivate-prompt-{{ $prompt->id }}"
                                            action="{{ route('admin.prompts.deactivate', $prompt) }}" method="POST"
                                            class="d-inline m-0">
                                            @csrf
                                            @method('PATCH')
                                            <button type="button"
                                                class="btn btn-link p-0 small text-decoration-none text-dark"
                                                data-confirm-form="deactivate-prompt-{{ $prompt->id }}"
                                                data-modal-title="Nonaktifkan prompt?"
                                                data-modal-description="“{{ $prompt->title }}” tidak akan ditawarkan pada pilihan prompt untuk jurnal baru. Jurnal yang sudah menggunakan prompt ini tidak berubah."
                                                data-confirm-label="Nonaktifkan Prompt">
                                                Nonaktifkan
                                            </button>
                                        </form>
                                    @else
                                        <span class="rf-text-subtle">&middot;</span>
                                        <form action="{{ route('admin.prompts.update', $prompt) }}" method="POST"
                                            class="d-inline m-0">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="1">
                                            <button type="submit"
                                                class="btn btn-link p-0 small text-decoration-none rf-text-olive fw-semibold">
                                                Aktifkan
                                            </button>
                                        </form>

                                        @if ($prompt->journal_entries_count === 0)
                                            <span class="rf-text-subtle">&middot;</span>
                                            <form id="purge-prompt-{{ $prompt->id }}"
                                                action="{{ route('admin.prompts.purge', $prompt) }}" method="POST"
                                                class="d-inline m-0">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button"
                                                    class="btn btn-link p-0 small text-decoration-none text-danger"
                                                    data-confirm-form="purge-prompt-{{ $prompt->id }}"
                                                    data-confirm-danger="1"
                                                    data-modal-title="Hapus prompt nonaktif?"
                                                    data-modal-description="Prompt “{{ $prompt->title }}” belum pernah dipakai jurnal apa pun dan akan dihapus permanen."
                                                    data-confirm-label="Ya, Hapus Prompt">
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
                                Belum ada prompt refleksi yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($prompts->hasPages())
        <div class="mt-3">{{ $prompts->links() }}</div>
    @endif

    <x-confirm-modal />
</x-admin-layout>
