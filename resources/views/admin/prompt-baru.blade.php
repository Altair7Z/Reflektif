<x-admin-layout title="Tambah Reflection Prompt — Reflektif" activeMenu="prompts">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Tambah Reflection Prompt</h1>
        <p class="small rf-text-muted mb-0">
            <a href="{{ route('admin.prompts.index') }}" class="rf-text-muted text-decoration-underline">Master Data</a>
            / Reflection Prompts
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
            <form action="{{ route('admin.prompts.store') }}" method="POST">
                @csrf

                <div class="rf-card-soft p-3 mb-3">
                    <label for="prompt-topic" class="rf-label">Topik *</label>
                    <input id="prompt-topic" name="topic" type="text" maxlength="50" required
                        list="prompt-topic-suggestions" value="{{ old('topic') }}"
                        placeholder="Pilih atau tulis topik (mis. belajar, emosi, syukur)..."
                        class="form-control rf-input">
                    <datalist id="prompt-topic-suggestions">
                        <option value="Belajar">
                        <option value="Emosi">
                        <option value="Keseharian">
                        <option value="Mindfulness">
                        <option value="Relasi">
                        <option value="Pertumbuhan">
                        <option value="Syukur">
                    </datalist>
                </div>

                <div class="rf-card-soft p-3 mb-3">
                    <label for="prompt-title" class="rf-label">Judul prompt *</label>
                    <input id="prompt-title" name="title" type="text" maxlength="150" required
                        value="{{ old('title') }}" placeholder="Tuliskan judul prompt"
                        class="form-control rf-input">
                </div>

                <div class="rf-card-soft p-3 mb-3">
                    <label for="prompt-question" class="rf-label">Pertanyaan refleksi *</label>
                    <textarea id="prompt-question" name="question" rows="4" required
                        placeholder="Tuliskan pertanyaan terbuka yang tenang dan tidak menghakimi..."
                        class="form-control rf-input">{{ old('question') }}</textarea>
                </div>

                <div class="rf-card-soft p-3 mb-3">
                    <label for="prompt-active" class="rf-label">Status</label>
                    <select id="prompt-active" name="is_active" class="form-select rf-input">
                        <option value="1" @selected(old('is_active', '1') === '1')>Aktif &middot; default</option>
                        <option value="0" @selected(old('is_active') === '0')>Nonaktif</option>
                    </select>
                </div>

                <p class="rf-text-muted small mb-3">Status tersedia: Aktif / Nonaktif. Tanda * wajib diisi.</p>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="rf-btn-primary">Tambah Prompt</button>
                    <a href="{{ route('admin.prompts.index') }}" class="rf-btn-secondary">Batal</a>
                </div>
            </form>
        </div>

        <aside class="col-12 col-lg-4">
            <div class="rf-card-soft p-4">
                <h2 class="h6 fw-bold mb-2">Pratinjau prompt</h2>
                <div class="rf-text-muted small mb-2">
                    <span id="pv-topic" class="text-capitalize">{{ old('topic') ?: 'Topik' }}</span>
                    &middot;
                    <span id="pv-title">{{ old('title') ?: 'Judul prompt' }}</span>
                </div>
                <p id="pv-question" class="small mb-3">
                    {{ old('question') ?: 'Prompt ini bersifat opsional. Pengguna tetap dapat melewati prompt dan menulis bebas.' }}
                </p>
            </div>
        </aside>
    </div>

    @push('scripts')
        <script>
            (function() {
                const topicInput = document.getElementById('prompt-topic');
                const titleInput = document.getElementById('prompt-title');
                const questionInput = document.getElementById('prompt-question');
                const pvTopic = document.getElementById('pv-topic');
                const pvTitle = document.getElementById('pv-title');
                const pvQuestion = document.getElementById('pv-question');

                function syncPreview() {
                    pvTopic.textContent = (topicInput.value || '').trim() || 'Topik';
                    pvTitle.textContent = (titleInput.value || '').trim() || 'Judul prompt';
                    pvQuestion.textContent = (questionInput.value || '').trim() ||
                        'Prompt ini bersifat opsional. Pengguna tetap dapat melewati prompt dan menulis bebas.';
                }

                [topicInput, titleInput, questionInput].forEach((el) => {
                    if (el) el.addEventListener('input', syncPreview);
                });
            })();
        </script>
    @endpush
</x-admin-layout>
