<x-admin-layout title="Edit Reflection Prompt — Reflektif" activeMenu="prompts">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Edit Reflection Prompt</h1>
        <p class="small rf-text-muted mb-0">
            <a href="{{ route('admin.prompts.index') }}" class="rf-text-muted text-decoration-underline">Master Data</a>
            / {{ $prompt->title }}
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
            <form action="{{ route('admin.prompts.update', $prompt) }}" method="POST">
                @csrf
                @method('PUT')

                <div class="rf-card-soft p-3 mb-3">
                    <label for="prompt-topic" class="rf-label">Topik *</label>
                    <input id="prompt-topic" name="topic" type="text" maxlength="50" required
                        list="prompt-topic-suggestions" value="{{ old('topic', $prompt->topic) }}"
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
                        value="{{ old('title', $prompt->title) }}" class="form-control rf-input">
                </div>

                <div class="rf-card-soft p-3 mb-3">
                    <label for="prompt-question" class="rf-label">Pertanyaan refleksi *</label>
                    <textarea id="prompt-question" name="question" rows="4" required
                        class="form-control rf-input">{{ old('question', $prompt->question) }}</textarea>
                </div>

                <div class="rf-card-soft p-3 mb-3">
                    <label for="prompt-active" class="rf-label">Status</label>
                    <select id="prompt-active" name="is_active" class="form-select rf-input">
                        <option value="1" @selected((string) old('is_active', $prompt->is_active ? '1' : '0') === '1')>Aktif</option>
                        <option value="0" @selected((string) old('is_active', $prompt->is_active ? '1' : '0') === '0')>Nonaktif</option>
                    </select>
                </div>

                <p class="rf-text-muted small mb-3">Status tersedia: Aktif / Nonaktif. Tanda * wajib diisi.</p>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="rf-btn-primary">Simpan Perubahan</button>
                    <a href="{{ route('admin.prompts.index') }}" class="rf-btn-secondary">Batal</a>
                </div>
            </form>
        </div>

        <aside class="col-12 col-lg-4">
            <div class="rf-card-soft p-4">
                <h2 class="h6 fw-bold mb-2">Pratinjau prompt</h2>
                <div class="rf-text-muted small mb-2">
                    <span id="pv-topic" class="text-capitalize">{{ old('topic', $prompt->topic) }}</span>
                    &middot;
                    <span id="pv-title">{{ old('title', $prompt->title) }}</span>
                </div>
                <p id="pv-question" class="small mb-0">{{ old('question', $prompt->question) }}</p>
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
                    pvQuestion.textContent = (questionInput.value || '').trim();
                }

                [topicInput, titleInput, questionInput].forEach((el) => {
                    if (el) el.addEventListener('input', syncPreview);
                });
            })();
        </script>
    @endpush
</x-admin-layout>
