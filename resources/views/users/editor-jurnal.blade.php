@extends('layout.app')

@php
    $isEditing = isset($journalEntry);
    $isAgendaSubmission = old('agenda_form') === '1';
    $selectedTags = array_map('intval', (array) old('tags', $isEditing ? $journalEntry->tags->modelKeys() : []));
    $selectedManualTags = $isAgendaSubmission
        ? []
        : array_values(array_unique(array_filter(array_map(
            fn ($v) => trim((string) $v),
            (array) old('tag_names', [])
        ))));
    $rawContentValue = ! $isAgendaSubmission
        ? (string) old('content', $isEditing ? $journalEntry->content_encrypted : '')
        : ($isEditing ? (string) $journalEntry->content_encrypted : '');
    $initialSanitizedContent = \App\Support\JournalContent::sanitize($rawContentValue);
    $initialEditableHtml = \App\Support\JournalContent::toEditableHtml($rawContentValue);
    $selectedGoals = array_map('intval', (array) old('goals', $isEditing ? $journalEntry->goals->modelKeys() : []));
    $currentVisibility = old('visibility', $isEditing ? $journalEntry->visibility : 'private');
    $currentEnergyScore = old('energy_score', $isEditing ? $journalEntry->energy_score : '');
    $hasEnergyScore = $currentEnergyScore !== null && $currentEnergyScore !== '';
    $selectedPromptId = (string) old('reflection_prompt_id', $isEditing ? $journalEntry->reflection_prompt_id : '');
    $selectedPrompt = $prompts->firstWhere('id', (int) $selectedPromptId);
    $hasReturnedFormInput = ! $isAgendaSubmission && (
        $errors->any()
        || old('title') !== null
        || old('content') !== null
        || old('reflection_prompt_id') !== null
    );
    $hideWritingAreaInitially = ! $isEditing && ! $hasReturnedFormInput;
    $displayDate = ($isEditing && $journalEntry->created_at ? $journalEntry->created_at : now())
        ->copy()
        ->timezone('Asia/Jakarta')
        ->locale('id')
        ->translatedFormat('l, d F Y · H.i') . ' WIB';
    $promptTopics = $prompts->pluck('topic')->filter()->unique()->sort()->values();
@endphp

@section('title', ($isEditing ? 'Edit Jurnal' : 'Jurnal Baru') . ' — Reflektif')

@section('content')
    <x-member-navbar />

    <main class="rf-container py-4 py-md-5">
        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
        @endif

        @if (! $isAgendaSubmission && $errors->any())
            <div class="rf-alert-danger small mb-4" role="alert">
                <p class="fw-semibold mb-1">Jurnal belum dapat disimpan. Periksa bagian berikut:</p>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @elseif ($errors->has('google'))
            <div class="rf-alert-danger small mb-4" role="alert">{{ $errors->first('google') }}</div>
        @endif

        <form id="journal-editor-form"
            action="{{ $isEditing ? route('journals.update', $journalEntry) : route('journals.store') }}"
            method="POST">
            @csrf
            @if ($isEditing)
                @method('PUT')
                <input type="hidden" name="sync_tags" value="1">
                <input type="hidden" name="sync_goals" value="1">
            @endif

            <div class="row g-5">
                {{-- Kolom Editor Kiri (sesuai frame Figma editor-jurnal) --}}
                <div class="col-12 col-xl-8 min-w-0">
                    {{-- Header Dokumen: Judul Halaman & Tanggal --}}
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-bottom rf-border-divider pb-3 mb-4">
                        <div>
                            <h1 class="h3 fw-bold rf-text-olive mb-0">{{ $isEditing ? 'Edit Jurnal' : 'Jurnal' }}</h1>
                            <p class="rf-text-subtle small mb-0">Catatan Harian</p>
                        </div>

                        <div class="small rf-text-muted text-sm-end">
                            {{ $displayDate }}
                        </div>
                    </div>

                    {{-- Area Metadata Atas (Judul, Tag, Tujuan) - Tersembunyi di Create hingga pilihan awal dipilih --}}
                    <div id="journal-top-meta-section" data-initial-gate-section
                        style="{{ $hideWritingAreaInitially ? 'display: none;' : '' }}">
                        {{-- Judul Jurnal Borderless --}}
                        <div class="mb-3">
                            <label for="title" class="visually-hidden">Judul jurnal</label>
                            <input id="title" name="title" type="text" maxlength="255" required
                                placeholder="Judul catatan refleksimu..."
                                value="{{ ! $isAgendaSubmission ? old('title', $isEditing ? $journalEntry->title : '') : ($isEditing ? $journalEntry->title : '') }}"
                                class="form-control border-0 bg-transparent shadow-none px-0 fs-2 fw-bold text-dark">
                            @if (! $isAgendaSubmission)
                                @error('title')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            @endif
                        </div>

                        {{-- Baris Tag (Kiri) & Dropdown Tujuan Terkait (Kanan) --}}
                        <div id="journal-tags-goals-bar"
                            class="d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3 mb-4">
                        {{-- Tambah Tag (Kiri) --}}
                        <div class="d-flex flex-wrap align-items-center gap-2 min-w-0 flex-grow-1" id="journal-tags-container">
                            <span class="small rf-text-subtle me-1">Tags :</span>
                            @foreach ($tags as $tag)
                                @php($checkedTag = in_array((int) $tag->id, $selectedTags, true))
                                <label class="d-inline-flex align-items-center gap-1 rounded-2 px-2 py-1 small tag-pill-label"
                                    data-tag-name="{{ \Illuminate\Support\Str::lower($tag->name) }}"
                                    style="cursor: pointer; background-color: {{ $checkedTag ? 'var(--rf-olive-soft)' : 'var(--rf-surface)' }}; border: 1px solid {{ $checkedTag ? 'var(--rf-btn-primary)' : 'var(--rf-border)' }};">
                                    <input type="checkbox" name="tags[]" value="{{ $tag->id }}"
                                        @checked($checkedTag) class="d-none tag-pill-checkbox">
                                    <span class="fw-medium">#{{ $tag->name }}</span>
                                </label>
                            @endforeach

                            <span id="manual-tag-chips" class="d-inline-flex flex-wrap align-items-center gap-2">
                                @foreach ($selectedManualTags as $manualTag)
                                    <span class="d-inline-flex align-items-center gap-1 rounded-2 px-2 py-1 small manual-tag-chip"
                                        data-manual-tag="{{ $manualTag }}"
                                        style="background-color: var(--rf-olive-soft); border: 1px solid var(--rf-btn-primary);">
                                        <input type="hidden" name="tag_names[]" value="{{ $manualTag }}">
                                        <span class="fw-medium">#{{ $manualTag }}</span>
                                        <button type="button" class="btn btn-link p-0 text-dark text-decoration-none lh-1 ms-1 remove-manual-tag"
                                            aria-label="Hapus tag {{ $manualTag }}">&times;</button>
                                    </span>
                                @endforeach
                            </span>

                            <div class="d-inline-flex align-items-center gap-1">
                                <input id="tag-manual-input" name="custom_tags" type="text" list="active-tag-suggestions"
                                    placeholder="+ tulis tag..."
                                    value="{{ ! $isAgendaSubmission ? old('custom_tags') : '' }}"
                                    class="form-control form-control-sm rf-input py-1 px-2"
                                    style="width: 10.5rem; font-size: 0.8125rem;"
                                    aria-label="Tulis tag manual">
                                <button type="button" id="btn-add-manual-tag"
                                    class="btn btn-sm rf-btn-secondary py-1 px-2" style="font-size: 0.78rem;">
                                    + Tambah
                                </button>
                            </div>

                            <datalist id="active-tag-suggestions">
                                @foreach ($tags as $tag)
                                    <option value="#{{ $tag->name }}"></option>
                                @endforeach
                            </datalist>
                        </div>

                        {{-- Tambah Tujuan Dropdown (Kanan) --}}
                        <div class="dropdown flex-shrink-0">
                            <button type="button" id="toggle-goals-picker"
                                class="rf-btn-secondary py-1 px-3 dropdown-toggle"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                Tujuan (<span id="selected-goals-count">{{ count($selectedGoals) }}</span>)
                            </button>

                            <div id="goals-picker-panel"
                                class="dropdown-menu dropdown-menu-end rf-card p-3 shadow-sm"
                                style="min-width: 17rem; max-width: 22rem; max-height: 16rem; overflow-y: auto;">
                                <div class="rf-text-subtle mb-2" style="font-size: 0.75rem;">
                                    Tujuan terkait &middot; opsional (boleh lebih dari satu)
                                </div>
                                @if (isset($goals) && $goals->isNotEmpty())
                                    <div class="d-flex flex-column gap-2">
                                        @foreach ($goals as $goal)
                                            @php($isArchivedGoal = $goal->status === 'archived')
                                            <label class="d-flex align-items-start gap-2 small {{ $isArchivedGoal ? 'rf-text-subtle' : '' }}"
                                                style="cursor: {{ $isArchivedGoal ? 'not-allowed' : 'pointer' }};">
                                                <input type="checkbox" name="goals[]" value="{{ $goal->id }}"
                                                    class="form-check-input m-0 mt-1 flex-shrink-0 goal-checkbox"
                                                    @checked(in_array((int) $goal->id, $selectedGoals, true))
                                                    @disabled($isArchivedGoal)>
                                                <span>
                                                    {{ $goal->title }}
                                                    @if ($isArchivedGoal)
                                                        &middot; Diarsipkan (tidak tersedia)
                                                    @elseif ($goal->status === 'completed')
                                                        &middot; Selesai
                                                    @endif
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="rf-text-muted small mb-0">
                                        Belum ada tujuan pertumbuhan.
                                        <a href="{{ route('goals.create') }}" class="rf-text-olive fw-semibold">Buat tujuan</a>
                                    </p>
                                @endif
                            </div>
                        </div>
                        </div>
                    </div>

                    {{-- Card Pop-up Refleksi Terpadu (di bawah Tag+Tujuan, di atas Area Tulis) --}}
                    <section id="guided-reflection-card" class="rf-card shadow-sm p-4 mb-4" aria-labelledby="guided-reflection-heading">
                        <div id="guided-reflection-heading" class="small fw-bold mb-1">Refleksi terpandu &middot; Opsional</div>
                        <div class="d-flex flex-wrap align-items-center gap-2 small mb-2">
                            <span class="fw-semibold">Topik:</span>
                            <select id="prompt-topic-filter" class="form-select form-select-sm rf-input"
                                style="width: auto; min-width: 7rem;" aria-label="Filter topik prompt">
                                <option value="">Semua</option>
                                @foreach ($promptTopics as $topic)
                                    <option value="{{ $topic }}">{{ ucfirst($topic) }}</option>
                                @endforeach
                            </select>
                            <span class="rf-text-muted">&middot;</span>
                            <span id="prompt-selected-title" class="fw-medium">{{ $selectedPrompt ? $selectedPrompt->title : 'Belum memilih prompt' }}</span>
                        </div>
                        <p id="prompt-card-helper" class="rf-text-muted small mb-3">
                            {{ $selectedPrompt ? 'Pertanyaan panduan dimasukkan ke area tulis dan dapat diedit atau dihapus bebas.' : 'Pilih pertanyaan pemantik bila ingin panduan refleksi, atau lewati dan tulis bebas.' }}
                        </p>
                        <div id="prompt-selector-box" class="mb-3" style="display: none;">
                            <label for="reflection_prompt_id" class="rf-label">Daftar pertanyaan panduan</label>
                            <select id="reflection_prompt_id" name="reflection_prompt_id" class="form-select rf-input">
                                <option value="">Tulis dengan bebas (tanpa prompt)</option>
                                @foreach ($prompts as $prompt)
                                    <option value="{{ $prompt->id }}"
                                        data-topic="{{ $prompt->topic }}"
                                        data-title="{{ $prompt->title }}"
                                        data-question="{{ $prompt->question }}"
                                        @selected($selectedPromptId === (string) $prompt->id)>
                                        [{{ ucfirst($prompt->topic) }}] {{ $prompt->title }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" id="btn-toggle-prompt-picker" class="rf-btn-primary py-1 px-3">
                                {{ $selectedPrompt ? 'Ganti prompt' : 'Pilih prompt' }}
                            </button>
                            <button type="button" id="clear-prompt-btn" class="rf-btn-secondary py-1 px-3">
                                Lewati, tulis bebas
                            </button>
                        </div>
                    </section>

                    <div id="guided-reflection-restore" class="align-items-center justify-content-between small rf-text-muted mb-3"
                        style="display: none;">
                        <span>Mode tulis bebas aktif (tanpa prompt panduan).</span>
                        <button type="button" id="btn-restore-guided-reflection"
                            class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold rf-text-olive">
                            Tampilkan Refleksi Terpandu
                        </button>
                    </div>

                    {{-- Area Tulis & Aksi Simpan/Terbitkan - Tersembunyi di Create hingga pilihan awal dipilih --}}
                    <div id="journal-bottom-editor-section" data-initial-gate-section
                        style="{{ $hideWritingAreaInitially ? 'display: none;' : '' }}">
                        {{-- Area Tulis Jurnal WYSIWYG (Quill 2.0.3) --}}
                        <div id="journal-write-area" class="mb-3">
                            <label for="content" class="visually-hidden">Isi jurnal</label>
                            <div class="rf-quill-wrap">
                                <div id="journal-rich-editor" aria-label="Isi jurnal">{!! $initialEditableHtml !!}</div>
                            </div>
                            <textarea id="content" name="content" rows="12" class="d-none">{{ $initialSanitizedContent }}</textarea>
                            @if (! $isAgendaSubmission)
                                @error('content')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            @endif
                            <div id="rich-editor-empty-error" class="text-danger small mt-1" style="display: none;">
                                Isi jurnal wajib diisi.
                            </div>
                        </div>

                        {{-- Aksi Simpan, Terbitkan, Visibilitas & Ekspor PDF (Bawah Area Tulis, Rata Kanan) --}}
                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 pt-2">
                            <select id="visibility" name="visibility" aria-label="Visibilitas jurnal"
                                class="form-select rf-input small" style="width: auto;">
                                <option value="private" @selected($currentVisibility === 'private')>Pribadi</option>
                                <option value="community" @selected($currentVisibility === 'community')>Komunitas</option>
                                <option value="public" @selected($currentVisibility === 'public')>Publik</option>
                            </select>
                            <button type="submit" name="status" value="draft" class="rf-btn-primary">
                                Save
                            </button>
                            <button type="submit" name="status" value="published" class="rf-btn-secondary">
                                Publish
                            </button>
                            @if ($isEditing)
                                <a href="{{ route('journals.export-pdf', $journalEntry) }}"
                                    class="rf-btn-secondary"
                                    title="Unduh jurnal sebagai PDF">
                                    <i class="fa-regular fa-file-pdf" aria-hidden="true"></i>
                                    <span>Ekspor PDF</span>
                                </a>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Sidebar Kanan (Agenda, Energy Score, AI Socratic Partner) --}}
                <aside class="col-12 col-xl-4">
                    <div class="border-start-lg ps-lg-4 d-flex flex-column gap-4">
                        {{-- Agenda --}}
                        <x-agenda-sidebar :dailyAgendas="$dailyAgendas ?? collect()"
                            :weeklyAgendas="$weeklyAgendas ?? collect()"
                            :hasGoogleConnection="$hasGoogleConnection ?? false"
                            heading="Agenda" />

                        {{-- Energy Score --}}
                        <section aria-labelledby="energy-score-heading">
                            <h2 id="energy-score-heading" class="h6 fw-bold mb-1">Energy Score</h2>
                            <p class="rf-text-muted small mb-1">Bagaimana Perasaanmu Hari Ini?</p>
                            <p class="rf-text-subtle mb-2" style="font-size: 0.78rem; line-height: 1.5;">
                                Energy Score adalah skala pencatat kondisi energi dan suasana hatimu dari <strong>-5</strong> (sangat lelah/tertekan) hingga <strong>+5</strong> (sangat tenang/berenergi). Skor ini dipakai untuk memetakan pola energimu di Beranda. Centang kotak di bawah bila ingin mencatatnya, lalu geser slider sesuai kondisimu saat menulis.
                            </p>

                            <label class="d-flex align-items-center gap-2 small rf-text-muted mb-2" style="cursor: pointer;">
                                <input type="checkbox" class="form-check-input m-0" data-energy-enabled @checked($hasEnergyScore)>
                                <span>Catat Energy Score</span>
                            </label>

                            <input id="energy_score" name="energy_score" type="range" min="-5" max="5" step="1"
                                value="{{ $hasEnergyScore ? $currentEnergyScore : 0 }}"
                                @disabled(! $hasEnergyScore) data-energy-range class="form-range">

                            <div class="d-flex align-items-center justify-content-between small rf-text-muted">
                                <span>-5</span>
                                <output class="rf-energy-badge py-0.5 px-2" style="font-size: 0.78rem;" for="energy_score"
                                    data-energy-output>
                                    {{ $hasEnergyScore && $currentEnergyScore > 0 ? '+' . $currentEnergyScore : ($hasEnergyScore ? $currentEnergyScore : '—') }}
                                </output>
                                <span>+5</span>
                            </div>
                            @error('energy_score')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </section>

                        {{-- AI Socratic Partner --}}
                        <section aria-labelledby="ai-partner-heading">
                            <h2 id="ai-partner-heading" class="h6 fw-bold mb-2">AI Socratic Partner</h2>

                            @if ($isEditing)
                                <div class="rf-card p-3 mb-2">
                                    <p class="small rf-text-muted mb-2">
                                        Aktifkan atau buka sesi refleksi Socratic AI untuk jurnal ini.
                                    </p>
                                    <a href="{{ route('journals.ai-interactions.index', $journalEntry) }}"
                                        class="rf-btn-secondary w-100">
                                        Mulai Refleksi
                                    </a>
                                </div>
                            @else
                                <div class="rf-card p-3">
                                    <p class="small rf-text-muted mb-0">
                                        Simpan jurnal terlebih dahulu, lalu aktifkan AI Socratic Partner dari halaman detail jurnal dengan persetujuan eksplisit.
                                    </p>
                                </div>
                            @endif

                            <a href="{{ $isEditing ? route('journals.show', $journalEntry) : route('journals.index') }}"
                                class="d-inline-block mt-3 small rf-text-muted">
                                &larr; {{ $isEditing ? 'Kembali ke detail jurnal' : 'Kembali ke Catatan' }}
                            </a>
                        </section>
                    </div>
                </aside>
            </div>
        </form>
    </main>

    <x-agenda-create-modal :dailyAgendas="$dailyAgendas ?? collect()"
        :weeklyAgendas="$weeklyAgendas ?? collect()"
        :hasGoogleConnection="$hasGoogleConnection ?? false" />
@endsection

@push('scripts')
    <script>
        (function() {
            // Tag pills visual toggle
            document.querySelectorAll('.tag-pill-checkbox').forEach((cb) => {
                cb.addEventListener('change', () => {
                    const label = cb.closest('.tag-pill-label');
                    if (!label) return;
                    label.style.backgroundColor = cb.checked ? 'var(--rf-olive-soft)' : 'var(--rf-surface)';
                    label.style.borderColor = cb.checked ? 'var(--rf-btn-primary)' : 'var(--rf-border)';
                });
            });

            // Energy Score slider
            const energyRange = document.querySelector('[data-energy-range]');
            const energyOutput = document.querySelector('[data-energy-output]');
            const energyEnabled = document.querySelector('[data-energy-enabled]');

            if (energyRange && energyOutput && energyEnabled) {
                energyEnabled.addEventListener('change', () => {
                    energyRange.disabled = !energyEnabled.checked;
                    if (energyEnabled.checked && energyOutput.textContent.trim() === '—') {
                        energyRange.value = 0;
                    }
                    const val = Number(energyRange.value);
                    energyOutput.textContent = energyEnabled.checked ? (val > 0 ? `+${val}` : String(val)) : '—';
                });

                energyRange.addEventListener('input', () => {
                    const val = Number(energyRange.value);
                    energyOutput.textContent = val > 0 ? `+${val}` : String(val);
                });
            }

            // Manual & quick-select tags
            const tagInput = document.getElementById('tag-manual-input');
            const addTagBtn = document.getElementById('btn-add-manual-tag');
            const manualTagChips = document.getElementById('manual-tag-chips');

            function addManualTagToken(rawToken) {
                if (!manualTagChips) return;
                const clean = String(rawToken || '')
                    .trim()
                    .replace(/^#+/, '')
                    .replace(/\s+/g, '-')
                    .toLowerCase();

                if (!clean || !/^[a-z0-9._-]+$/.test(clean)) {
                    return;
                }

                // Bila sudah ada pill bawaan dengan nama sama, cukup centang pill tersebut
                const existingBuiltIn = Array.from(document.querySelectorAll('.tag-pill-label')).find(
                    (el) => el.getAttribute('data-tag-name') === clean
                );
                if (existingBuiltIn) {
                    const cb = existingBuiltIn.querySelector('.tag-pill-checkbox');
                    if (cb && !cb.checked) {
                        cb.checked = true;
                        cb.dispatchEvent(new Event('change'));
                    }
                    return;
                }

                // Hindari duplikasi chip manual dengan nama sama
                const duplicateChip = Array.from(manualTagChips.querySelectorAll('.manual-tag-chip')).find(
                    (el) => el.getAttribute('data-manual-tag') === clean
                );
                if (duplicateChip) {
                    return;
                }

                const chip = document.createElement('span');
                chip.className = 'd-inline-flex align-items-center gap-1 rounded-2 px-2 py-1 small manual-tag-chip';
                chip.setAttribute('data-manual-tag', clean);
                chip.style.backgroundColor = 'var(--rf-olive-soft)';
                chip.style.border = '1px solid var(--rf-btn-primary)';

                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'tag_names[]';
                hidden.value = clean;

                const text = document.createElement('span');
                text.className = 'fw-medium';
                text.textContent = `#${clean}`;

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'btn btn-link p-0 text-dark text-decoration-none lh-1 ms-1 remove-manual-tag';
                removeBtn.setAttribute('aria-label', `Hapus tag ${clean}`);
                removeBtn.innerHTML = '&times;';

                chip.appendChild(hidden);
                chip.appendChild(text);
                chip.appendChild(removeBtn);
                manualTagChips.appendChild(chip);
            }

            if (manualTagChips) {
                manualTagChips.addEventListener('click', (e) => {
                    const btn = e.target.closest('.remove-manual-tag');
                    if (btn) {
                        const chip = btn.closest('.manual-tag-chip');
                        if (chip) chip.remove();
                    }
                });
            }

            function commitTagInput() {
                if (!tagInput) return;
                const parts = tagInput.value.split(/[\s,]+/).filter(Boolean);
                parts.forEach(addManualTagToken);
                tagInput.value = '';
            }

            if (addTagBtn) {
                addTagBtn.addEventListener('click', () => {
                    commitTagInput();
                    if (tagInput) tagInput.focus();
                });
            }

            if (tagInput) {
                tagInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ',') {
                        e.preventDefault();
                        commitTagInput();
                    }
                });
            }

            // Quill 2.0.3 rich text editor (format disesuaikan dengan whitelist JournalContent)
            const editorForm = document.getElementById('journal-editor-form');
            const richEditorEl = document.getElementById('journal-rich-editor');
            const contentArea = document.getElementById('content');
            const emptyErrorEl = document.getElementById('rich-editor-empty-error');
            let quillEditor = null;

            function syncQuillContent() {
                if (!quillEditor || !contentArea) return true;
                const isEmpty = quillEditor.getText().replace(/\u00A0/g, ' ').trim() === '';
                contentArea.value = isEmpty
                    ? ''
                    : (typeof quillEditor.getSemanticHTML === 'function'
                        ? quillEditor.getSemanticHTML().trim()
                        : quillEditor.root.innerHTML.trim());
                if (!isEmpty && emptyErrorEl) {
                    emptyErrorEl.style.display = 'none';
                }
                return !isEmpty;
            }

            if (richEditorEl && typeof Quill !== 'undefined') {
                quillEditor = new Quill(richEditorEl, {
                    theme: 'snow',
                    placeholder: 'Mulai tulis apa yang kamu pikirkan atau rasakan hari ini...',
                    formats: ['bold', 'italic', 'underline', 'strike', 'header', 'list', 'blockquote'],
                    modules: {
                        toolbar: [
                            ['bold', 'italic', 'underline', 'strike'],
                            [{ header: 1 }, { header: 2 }, { header: 3 }],
                            [{ list: 'bullet' }, { list: 'ordered' }],
                            ['blockquote', 'clean'],
                        ],
                    },
                });
                quillEditor.on('text-change', syncQuillContent);
            }

            if (editorForm) {
                editorForm.addEventListener('submit', (e) => {
                    commitTagInput();
                    if (!syncQuillContent()) {
                        e.preventDefault();
                        if (emptyErrorEl) emptyErrorEl.style.display = 'block';
                        if (quillEditor) quillEditor.focus();
                    }
                });
            }

            // Prompt picker, topic filter, initial create gate & Quill prompt injection
            const gatedSections = document.querySelectorAll('[data-initial-gate-section]');
            const guidedCard = document.getElementById('guided-reflection-card');
            const restoreGuidedWrap = document.getElementById('guided-reflection-restore');
            const restoreGuidedBtn = document.getElementById('btn-restore-guided-reflection');
            const promptBtn = document.getElementById('btn-toggle-prompt-picker');
            const promptBox = document.getElementById('prompt-selector-box');
            const promptSelect = document.getElementById('reflection_prompt_id');
            const topicFilter = document.getElementById('prompt-topic-filter');
            const clearPromptBtn = document.getElementById('clear-prompt-btn');
            const pvTitle = document.getElementById('prompt-selected-title');
            const pvCardHelper = document.getElementById('prompt-card-helper');

            const promptState = {
                isCardVisible: true,
                isPickerOpen: false,
                hasRevealedEditor: {{ $hideWritingAreaInitially ? 'false' : 'true' }},
            };

            function renderPromptState() {
                gatedSections.forEach((section) => {
                    section.style.display = promptState.hasRevealedEditor ? '' : 'none';
                });
                if (guidedCard) {
                    guidedCard.style.display = promptState.isCardVisible ? '' : 'none';
                }
                if (restoreGuidedWrap) {
                    restoreGuidedWrap.style.display = promptState.isCardVisible ? 'none' : 'flex';
                }
                if (promptBox) {
                    promptBox.style.display = (promptState.isCardVisible && promptState.isPickerOpen) ? 'block' : 'none';
                }
            }

            function filterPromptOptions(selectedTopic) {
                if (!promptSelect) return;
                const normalizedTopic = (selectedTopic || '').toLowerCase();
                Array.from(promptSelect.options).forEach((opt) => {
                    if (!opt.value) {
                        opt.hidden = false;
                        return;
                    }
                    const optTopic = (opt.getAttribute('data-topic') || '').toLowerCase();
                    opt.hidden = normalizedTopic !== '' && optTopic !== normalizedTopic;
                });
            }

            function refreshPromptDisplay() {
                if (!promptSelect) return;
                const opt = promptSelect.options[promptSelect.selectedIndex];
                if (!promptSelect.value || !opt) {
                    if (pvTitle) pvTitle.textContent = 'Belum memilih prompt';
                    if (pvCardHelper) pvCardHelper.textContent = 'Pilih pertanyaan pemantik bila ingin panduan refleksi, atau lewati dan tulis bebas.';
                    if (promptBtn) promptBtn.textContent = 'Pilih prompt';
                    return;
                }
                if (pvTitle) pvTitle.textContent = opt.getAttribute('data-title') || opt.textContent;
                if (pvCardHelper) pvCardHelper.textContent = 'Pertanyaan panduan dimasukkan ke area tulis dan dapat diedit atau dihapus bebas.';
                if (promptBtn) promptBtn.textContent = 'Ganti prompt';
            }

            function injectPromptQuestionToQuill(questionText) {
                if (!quillEditor || !questionText) return;

                const blockquote = document.createElement('blockquote');
                const strong = document.createElement('strong');
                strong.textContent = questionText;
                blockquote.appendChild(strong);
                const promptHtml = `${blockquote.outerHTML}<p><br></p>`;

                const currentText = quillEditor.getText().replace(/\u00A0/g, ' ').trim();
                if (currentText === '') {
                    const delta = quillEditor.clipboard.convert({ html: promptHtml });
                    quillEditor.setContents(delta, 'user');
                } else {
                    const existingHtml = typeof quillEditor.getSemanticHTML === 'function'
                        ? quillEditor.getSemanticHTML()
                        : quillEditor.root.innerHTML;
                    const delta = quillEditor.clipboard.convert({ html: `${existingHtml}${promptHtml}` });
                    quillEditor.setContents(delta, 'user');
                }

                const nextCursor = Math.max(0, quillEditor.getLength() - 1);
                quillEditor.setSelection(nextCursor, 0, 'user');
                syncQuillContent();
                quillEditor.focus();
            }

            if (promptBtn && promptBox) {
                promptBtn.addEventListener('click', () => {
                    promptState.hasRevealedEditor = true;
                    promptState.isPickerOpen = !promptState.isPickerOpen;
                    renderPromptState();
                });
            }

            if (promptSelect) {
                promptSelect.addEventListener('change', () => {
                    promptState.hasRevealedEditor = true;
                    promptState.isCardVisible = true;
                    if (promptSelect.value) {
                        promptState.isPickerOpen = false;
                    }
                    refreshPromptDisplay();
                    renderPromptState();

                    const selectedOption = promptSelect.options[promptSelect.selectedIndex];
                    const selectedQuestion = selectedOption ? (selectedOption.getAttribute('data-question') || '').trim() : '';
                    if (promptSelect.value && selectedQuestion !== '') {
                        injectPromptQuestionToQuill(selectedQuestion);
                    }
                });
            }

            if (topicFilter && promptSelect) {
                topicFilter.addEventListener('change', () => {
                    filterPromptOptions(topicFilter.value);
                });
            }

            if (clearPromptBtn && promptSelect) {
                clearPromptBtn.addEventListener('click', () => {
                    promptSelect.value = '';
                    if (topicFilter) {
                        topicFilter.value = '';
                        filterPromptOptions('');
                    }
                    promptState.hasRevealedEditor = true;
                    promptState.isPickerOpen = false;
                    promptState.isCardVisible = false;
                    refreshPromptDisplay();
                    renderPromptState();
                    if (quillEditor) {
                        quillEditor.focus();
                    }
                });
            }

            if (restoreGuidedBtn) {
                restoreGuidedBtn.addEventListener('click', () => {
                    promptState.hasRevealedEditor = true;
                    promptState.isCardVisible = true;
                    renderPromptState();
                });
            }

            refreshPromptDisplay();
            renderPromptState();

            // Multi-goal dropdown counter
            const selectedCountEl = document.getElementById('selected-goals-count');
            const goalCheckboxes = document.querySelectorAll('.goal-checkbox');

            goalCheckboxes.forEach((cb) => {
                cb.addEventListener('change', () => {
                    if (!selectedCountEl) return;
                    const count = Array.from(goalCheckboxes).filter((el) => el.checked).length;
                    selectedCountEl.textContent = String(count);
                });
            });
        })();
    </script>
@endpush
