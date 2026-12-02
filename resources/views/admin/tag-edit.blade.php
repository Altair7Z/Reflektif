<x-admin-layout title="Edit Tag — Reflektif" activeMenu="tags">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Edit Tag</h1>
        <p class="small rf-text-muted mb-0">
            <a href="{{ route('admin.tags.index') }}" class="rf-text-muted text-decoration-underline">Master Data</a>
            / {{ $tag->name }}
        </p>
    </header>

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
        <div class="col-12 col-lg-8">
            <form action="{{ route('admin.tags.update', $tag) }}" method="POST">
                @csrf
                @method('PUT')

                <div class="rf-card-soft p-3 mb-3">
                    <label for="tag-name" class="rf-label">Nama tag *</label>
                    <input id="tag-name" name="name" type="text" maxlength="50" required
                        value="{{ old('name', $tag->name) }}" class="form-control rf-input">
                </div>

                <div class="rf-card-soft p-3 mb-3">
                    <label for="tag-slug-preview" class="rf-label">Pratinjau format URL (otomatis)</label>
                    <input id="tag-slug-preview" type="text" readonly disabled
                        value="{{ \Illuminate\Support\Str::slug((string) old('name', $tag->name)) }}"
                        class="form-control rf-input rf-text-muted">
                </div>

                <div class="rf-card-soft p-3 mb-3">
                    <label for="tag-active" class="rf-label">Status</label>
                    <select id="tag-active" name="is_active" class="form-select rf-input">
                        <option value="1" @selected((string) old('is_active', $tag->is_active ? '1' : '0') === '1')>Aktif</option>
                        <option value="0" @selected((string) old('is_active', $tag->is_active ? '1' : '0') === '0')>Nonaktif</option>
                    </select>
                </div>

                <p class="rf-text-muted small mb-3">Status tersedia: Aktif / Nonaktif. Tanda * wajib diisi.</p>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="rf-btn-primary">Simpan Perubahan</button>
                    <a href="{{ route('admin.tags.index') }}" class="rf-btn-secondary">Batal</a>
                </div>
            </form>
        </div>

        <aside class="col-12 col-lg-4">
            <div class="rf-card-soft p-4">
                <h2 class="h6 fw-bold mb-2">Penggunaan tag</h2>
                <p class="rf-text-muted small lh-base mb-0">
                    Tag aktif dapat dipilih untuk jurnal baru. Menonaktifkan tag tidak menghapus tag dari jurnal yang sudah ada.
                </p>
            </div>
        </aside>
    </div>

    @push('scripts')
        <script>
            (function() {
                const nameInput = document.getElementById('tag-name');
                const slugInput = document.getElementById('tag-slug-preview');
                if (!nameInput || !slugInput) return;
                nameInput.addEventListener('input', () => {
                    slugInput.value = nameInput.value.toLowerCase().trim()
                        .replace(/[^a-z0-9\s-]/g, '').replace(/\s+/g, '-').replace(/-+/g, '-');
                });
            })();
        </script>
    @endpush
</x-admin-layout>
