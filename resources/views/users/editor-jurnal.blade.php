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
                <div class="col-12 col-xl-8">
                    {{-- Header Dokumen: Jurnal / Tanggal / Save & Publish --}}
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-bottom rf-border-divider pb-3 mb-4">
                        <div>
                            <h1 class="h3 fw-bold rf-text-olive mb-0">{{ $isEditing ? 'Edit Jurnal' : 'Jurnal' }}</h1>
                            <p class="rf-text-subtle small mb-0">Catatan Harian</p>
                        </div>

                        <div class="small rf-text-muted text-center">
                            {{ $displayDate }}
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <select id="visibility" name="visibility" aria-label="Visibilitas jurnal"
                                class="form-select rf-input py-1.5 small" style="width: auto;">
                                <option value="private" @selected($currentVisibility === 'private')>Pribadi</option>
                                <option value="community" @selected($currentVisibility === 'community')>Komunitas</option>
                                <option value="public" @selected($currentVisibility === 'public')>Publik</option>
                            </select>
                            <button type="submit" name="status" value="draft" class="rf-btn-primary py-1.5 px-3">
                                Save
                            </button>
                            <button type="submit" name="status" value="published" class="rf-btn-secondary py-1.5 px-3">
                                Publish
                            </button>
                        </div>
                    </div>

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

                    {{-- Inline Tags Pills + Input Manual oleh User --}}
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-4" id="journal-tags-container">
                        <span class="small rf-text-subtle me-1">Tags :</span>
                        @foreach ($tags as $tag)
                            @php($checkedTag = in_array((int) $tag->id, $selectedTags, true))
                            <label class="d-inline-flex align-items-center gap-1 rounded-2 px-2.5 py-1 small tag-pill-label"
                                data-tag-name="{{ \Illuminate\Support\Str::lower($tag->name) }}"
                                style="cursor: pointer; background-color: {{ $checkedTag ? 'var(--rf-olive-soft)' : 'var(--rf-surface)' }}; border: 1px solid {{ $checkedTag ? 'var(--rf-btn-primary)' : 'var(--rf-border)' }};">
                                <input type="checkbox" name="tags[]" value="{{ $tag->id }}"
                                    @checked($checkedTag) class="d-none tag-pill-checkbox">
                                <span class="fw-medium">#{{ $tag->name }}</span>
                            </label>
                        @endforeach

                        <span id="manual-tag-chips" class="d-inline-flex flex-wrap align-items-center gap-2">
                            @foreach ($selectedManualTags as $manualTag)
                                <span class="d-inline-flex align-items-center gap-1 rounded-2 px-2.5 py-1 small manual-tag-chip"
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

                    {{-- Area Tulis Jurnal Seamless WYSIWYG (Notepad-style) --}}
                    <div class="mb-3">
                        <label for="journal-rich-editor" class="visually-hidden">Isi jurnal</label>
                        <div id="journal-rich-editor"
                            contenteditable="true"
                            role="textbox"
                            aria-multiline="true"
                            aria-label="Isi jurnal"
                            data-placeholder="Mulai tulis apa yang kamu pikirkan atau rasakan hari ini..."
                            class="rf-rich-editor">{!! $initialEditableHtml !!}</div>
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

                    {{-- Toolbar Format Ringkas WYSIWYG (B I U S | H1 H2 H3 | Simbol List & Kutip) --}}
                    <div class="d-inline-flex flex-wrap align-items-center gap-1 rf-card rf-rich-toolbar px-2 py-1 mb-4"
                        role="toolbar" aria-label="Format penulisan jurnal">
                        <button type="button" class="btn btn-sm border-0 fw-bold rf-format-btn"
                            data-rich-cmd="bold" title="Tebal (Ctrl+B)">B</button>
                        <button type="button" class="btn btn-sm border-0 fst-italic rf-format-btn"
                            data-rich-cmd="italic" title="Miring (Ctrl+I)">I</button>
                        <button type="button" class="btn btn-sm border-0 text-decoration-underline rf-format-btn"
                            data-rich-cmd="underline" title="Garis bawah (Ctrl+U)">U</button>
                        <button type="button" class="btn btn-sm border-0 text-decoration-line-through rf-format-btn"
                            data-rich-cmd="strikeThrough" title="Coret">S</button>
                        <span class="vr mx-1" style="height: 16px;"></span>
                        <button type="button" class="btn btn-sm border-0 fw-semibold rf-format-btn"
                            data-rich-block="H1" title="Heading 1">H1</button>
                        <button type="button" class="btn btn-sm border-0 fw-semibold rf-format-btn"
                            data-rich-block="H2" title="Heading 2">H2</button>
                        <button type="button" class="btn btn-sm border-0 fw-semibold rf-format-btn"
                            data-rich-block="H3" title="Heading 3">H3</button>
                        <span class="vr mx-1" style="height: 16px;"></span>
                        <button type="button" class="btn btn-sm border-0 rf-format-btn"
                            data-rich-cmd="insertUnorderedList" title="Daftar poin" aria-label="Daftar poin">
                            <i class="fa-solid fa-list-ul" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-sm border-0 rf-format-btn"
                            data-rich-cmd="insertOrderedList" title="Daftar bernomor" aria-label="Daftar bernomor">
                            <i class="fa-solid fa-list-ol" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-sm border-0 rf-format-btn"
                            data-rich-block="BLOCKQUOTE" title="Kutipan" aria-label="Kutipan">
                            <i class="fa-solid fa-quote-left" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-sm border-0 rf-format-btn rf-text-muted"
                            data-rich-clear title="Hapus format" aria-label="Hapus format">T<sub>x</sub></button>
                    </div>

                    {{-- Refleksi Terpandu · Opsional --}}
                    <section class="rf-card p-4 mb-4" aria-labelledby="guided-reflection-heading">
                        <div id="guided-reflection-heading" class="small fw-bold mb-1">
                            Refleksi terpandu &middot; Opsional
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 small mb-2">
                            <span class="fw-semibold">Topik:</span>
                            <select id="prompt-topic-filter" class="form-select form-select-sm rf-input py-0 px-2"
                                style="width: auto;" aria-label="Filter topik prompt">
                                <option value="">Semua</option>
                                @foreach ($promptTopics as $topic)
                                    <option value="{{ $topic }}">{{ ucfirst($topic) }}</option>
                                @endforeach
                            </select>
                            <span class="rf-text-muted">&middot;</span>
                            <span id="prompt-selected-title" class="fw-medium">
                                {{ $selectedPrompt ? $selectedPrompt->title : 'Belum memilih prompt' }}
                            </span>
                        </div>

                        <p id="prompt-selected-question" class="rf-text-muted small mb-3">
                            {{ $selectedPrompt ? $selectedPrompt->question : 'Pilih pertanyaan pemantik bila ingin panduan refleksi, atau lewati dan tulis bebas.' }}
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
                            <button type="button" id="btn-toggle-prompt-picker" class="rf-btn-primary py-1.5 px-3">
                                {{ $selectedPrompt ? 'Ganti prompt' : 'Pilih prompt' }}
                            </button>
                            <button type="button" id="clear-prompt-btn" class="rf-btn-secondary py-1.5 px-3">
                                Lewati, tulis bebas
                            </button>
                        </div>
                    </section>

                    {{-- Tujuan Terkait · Opsional --}}
                    <section class="pt-2">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div>
                                <div class="small fw-semibold">
                                    Tujuan terkait (<span id="selected-goals-count">{{ count($selectedGoals) }}</span>) &middot; opsional
                                </div>
                                <div class="rf-text-subtle small">Boleh memilih lebih dari satu tujuan</div>
                            </div>
                            <button type="button" id="toggle-goals-picker" class="rf-btn-secondary py-1.5 px-3">
                                Pilih tujuan &#9662;
                            </button>
                        </div>

                        <div id="goals-picker-panel" class="rf-card p-3 mt-3" style="display: none;">
                            @if (isset($goals) && $goals->isNotEmpty())
                                <div class="d-flex flex-column gap-2">
                                    @foreach ($goals as $goal)
                                        @php($isArchivedGoal = $goal->status === 'archived')
                                        <label class="d-flex align-items-center gap-2 small {{ $isArchivedGoal ? 'rf-text-subtle' : '' }}"
                                            style="cursor: {{ $isArchivedGoal ? 'not-allowed' : 'pointer' }};">
                                            <input type="checkbox" name="goals[]" value="{{ $goal->id }}"
                                                class="form-check-input m-0 goal-checkbox"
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
                    </section>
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
                            <p class="rf-text-muted small mb-2">Bagaimana Perasaanmu Hari Ini?</p>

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
                chip.className = 'd-inline-flex align-items-center gap-1 rounded-2 px-2.5 py-1 small manual-tag-chip';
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

            // WYSIWYG Notepad-style rich text editor
            const editorForm = document.getElementById('journal-editor-form');
            const richEditor = document.getElementById('journal-rich-editor');
            const contentArea = document.getElementById('content');
            const emptyErrorEl = document.getElementById('rich-editor-empty-error');

            try {
                document.execCommand('defaultParagraphSeparator', false, 'p');
            } catch (e) {}

            function syncRichContent() {
                if (!richEditor || !contentArea) return;
                const plainText = richEditor.textContent.replace(/\u00A0/g, ' ').trim();
                contentArea.value = plainText === '' ? '' : richEditor.innerHTML.trim();
                if (emptyErrorEl && plainText !== '') {
                    emptyErrorEl.style.display = 'none';
                }
            }

            function currentBlockTag() {
                if (!richEditor) return 'P';
                const sel = window.getSelection();
                if (!sel || sel.rangeCount === 0) return 'P';
                let node = sel.anchorNode;
                while (node && node !== richEditor) {
                    if (node.nodeType === 1) {
                        const tag = node.nodeName.toUpperCase();
                        if (['H1', 'H2', 'H3', 'BLOCKQUOTE', 'P', 'LI'].includes(tag)) {
                            return tag;
                        }
                    }
                    node = node.parentNode;
                }
                return 'P';
            }

            function refreshToolbarActiveStates() {
                if (!richEditor) return;
                const activeInside = richEditor === document.activeElement || richEditor.contains(window.getSelection()?.anchorNode || null);
                document.querySelectorAll('[data-rich-cmd]').forEach((btn) => {
                    const cmd = btn.getAttribute('data-rich-cmd');
                    let isActive = false;
                    if (activeInside) {
                        try {
                            isActive = document.queryCommandState(cmd);
                        } catch (e) {
                            isActive = false;
                        }
                    }
                    btn.classList.toggle('active', Boolean(isActive));
                });

                const block = activeInside ? currentBlockTag() : '';
                document.querySelectorAll('[data-rich-block]').forEach((btn) => {
                    const target = btn.getAttribute('data-rich-block');
                    btn.classList.toggle('active', target === block);
                });
            }

            document.querySelectorAll('.rf-rich-toolbar .rf-format-btn').forEach((btn) => {
                // Pertahankan seleksi teks editor saat tombol format ditekan
                btn.addEventListener('mousedown', (e) => e.preventDefault());
            });

            document.querySelectorAll('[data-rich-cmd]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (!richEditor) return;
                    richEditor.focus();
                    const cmd = btn.getAttribute('data-rich-cmd');
                    document.execCommand(cmd, false, null);
                    syncRichContent();
                    refreshToolbarActiveStates();
                });
            });

            document.querySelectorAll('[data-rich-block]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (!richEditor) return;
                    richEditor.focus();
                    const desired = btn.getAttribute('data-rich-block');
                    const activeBlock = currentBlockTag();
                    const targetBlock = (desired !== 'P' && activeBlock === desired) ? 'P' : desired;
                    document.execCommand('formatBlock', false, targetBlock);
                    syncRichContent();
                    refreshToolbarActiveStates();
                });
            });

            const clearFormatBtn = document.querySelector('[data-rich-clear]');
            if (clearFormatBtn) {
                clearFormatBtn.addEventListener('click', () => {
                    if (!richEditor) return;
                    richEditor.focus();
                    document.execCommand('removeFormat', false, null);
                    document.execCommand('formatBlock', false, 'P');
                    syncRichContent();
                    refreshToolbarActiveStates();
                });
            }

            if (richEditor) {
                richEditor.addEventListener('input', () => {
                    syncRichContent();
                    refreshToolbarActiveStates();
                });
                richEditor.addEventListener('keyup', refreshToolbarActiveStates);
                richEditor.addEventListener('mouseup', refreshToolbarActiveStates);
                richEditor.addEventListener('blur', syncRichContent);
                richEditor.addEventListener('paste', (e) => {
                    e.preventDefault();
                    const text = (e.clipboardData || window.clipboardData).getData('text/plain');
                    document.execCommand('insertText', false, text);
                    syncRichContent();
                });
                document.addEventListener('selectionchange', refreshToolbarActiveStates);
            }

            if (editorForm) {
                editorForm.addEventListener('submit', (e) => {
                    commitTagInput();
                    syncRichContent();
                    if (contentArea && contentArea.value.trim() === '') {
                        e.preventDefault();
                        if (emptyErrorEl) emptyErrorEl.style.display = 'block';
                        if (richEditor) richEditor.focus();
                    }
                });
            }

            // Prompt picker & topic filter
            const promptBtn = document.getElementById('btn-toggle-prompt-picker');
            const promptBox = document.getElementById('prompt-selector-box');
            const promptSelect = document.getElementById('reflection_prompt_id');
            const topicFilter = document.getElementById('prompt-topic-filter');
            const clearPromptBtn = document.getElementById('clear-prompt-btn');
            const pvTitle = document.getElementById('prompt-selected-title');
            const pvQuestion = document.getElementById('prompt-selected-question');

            if (promptBtn && promptBox) {
                promptBtn.addEventListener('click', () => {
                    promptBox.style.display = promptBox.style.display === 'none' ? 'block' : 'none';
                });
            }

            function refreshPromptDisplay() {
                if (!promptSelect) return;
                const opt = promptSelect.options[promptSelect.selectedIndex];
                if (!promptSelect.value || !opt) {
                    pvTitle.textContent = 'Belum memilih prompt';
                    pvQuestion.textContent = 'Pilih pertanyaan pemantik bila ingin panduan refleksi, atau lewati dan tulis bebas.';
                    if (promptBtn) promptBtn.textContent = 'Pilih prompt';
                    return;
                }
                pvTitle.textContent = opt.getAttribute('data-title') || opt.textContent;
                pvQuestion.textContent = opt.getAttribute('data-question') || '';
                if (promptBtn) promptBtn.textContent = 'Ganti prompt';
            }

            if (promptSelect) {
                promptSelect.addEventListener('change', refreshPromptDisplay);
            }

            if (topicFilter && promptSelect) {
                topicFilter.addEventListener('change', () => {
                    const selectedTopic = topicFilter.value.toLowerCase();
                    Array.from(promptSelect.options).forEach((opt) => {
                        if (!opt.value) {
                            opt.hidden = false;
                            return;
                        }
                        const optTopic = (opt.getAttribute('data-topic') || '').toLowerCase();
                        opt.hidden = selectedTopic !== '' && optTopic !== selectedTopic;
                    });
                });
            }

            if (clearPromptBtn && promptSelect) {
                clearPromptBtn.addEventListener('click', () => {
                    promptSelect.value = '';
                    refreshPromptDisplay();
                });
            }

            // Multi-goal picker
            const toggleGoalsBtn = document.getElementById('toggle-goals-picker');
            const goalsPanel = document.getElementById('goals-picker-panel');
            const selectedCountEl = document.getElementById('selected-goals-count');
            const goalCheckboxes = document.querySelectorAll('.goal-checkbox');

            if (toggleGoalsBtn && goalsPanel) {
                toggleGoalsBtn.addEventListener('click', () => {
                    goalsPanel.style.display = goalsPanel.style.display === 'none' ? 'block' : 'none';
                });
            }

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
