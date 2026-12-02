@props([
    'dailyAgendas' => collect(),
    'weeklyAgendas' => collect(),
    'hasGoogleConnection' => false,
])

@php
    $allAgendas = $dailyAgendas->concat($weeklyAgendas);
    $isAgendaErrorOpen = old('agenda_form') === '1' && $errors->any();
@endphp

{{-- Form aksi agenda ditempatkan di luar form utama halaman agar tidak terjadi nested form HTML --}}
@foreach ($allAgendas as $agenda)
    <form id="agenda-toggle-form-{{ $agenda->id }}" action="{{ route('agendas.toggle', $agenda) }}" method="POST" class="d-none">
        @csrf
        @method('PATCH')
    </form>
    @if ($hasGoogleConnection && $agenda->google_sync_status !== 'synced')
        <form id="agenda-sync-form-{{ $agenda->id }}" action="{{ route('agendas.sync', $agenda) }}" method="POST" class="d-none">
            @csrf
        </form>
    @endif
    <form id="agenda-destroy-form-{{ $agenda->id }}" action="{{ route('agendas.destroy', $agenda) }}" method="POST" class="d-none">
        @csrf
        @method('DELETE')
    </form>
@endforeach

{{-- Modal Tambah Agenda Manual + Sinkron Google Calendar --}}
<div id="modal-create-agenda" class="rf-modal-backdrop"
    style="display: {{ $isAgendaErrorOpen ? 'flex' : 'none' }};"
    role="dialog" aria-modal="true" aria-labelledby="modal-agenda-title">
    <div class="rf-modal-dialog" style="max-width: 32rem;">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h2 id="modal-agenda-title" class="h5 fw-bold mb-0">Tambah Agenda</h2>
            <button type="button" data-close-agenda-modal aria-label="Tutup modal"
                class="btn btn-link p-0 fs-4 text-dark text-decoration-none lh-1">
                &times;
            </button>
        </div>

        @if ($isAgendaErrorOpen)
            <div class="rf-alert-danger small mb-3" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('agendas.store') }}" method="POST">
            @csrf
            <input type="hidden" name="agenda_form" value="1">

            <div class="mb-3">
                <label for="agenda-title" class="rf-label">Judul Agenda</label>
                <input id="agenda-title" name="title" type="text" maxlength="150" required
                    placeholder="Contoh: Review tugas CBT atau jadwal belajar"
                    value="{{ old('agenda_form') === '1' ? old('title') : '' }}"
                    class="form-control rf-input">
            </div>

            <div class="row g-3 mb-3">
                <div class="col-12 col-sm-4">
                    <label for="agenda-period" class="rf-label">Kategori</label>
                    <select id="agenda-period" name="period" class="form-select rf-input">
                        <option value="daily" @selected(old('period', 'daily') === 'daily')>Hari Ini</option>
                        <option value="weekly" @selected(old('period') === 'weekly')>Mingguan</option>
                    </select>
                </div>
                <div class="col-6 col-sm-4">
                    <label for="agenda-date" class="rf-label">Tanggal (WIB)</label>
                    <input id="agenda-date" name="scheduled_date" type="date"
                        value="{{ old('agenda_form') === '1' ? old('scheduled_date') : now('Asia/Jakarta')->toDateString() }}"
                        class="form-control rf-input">
                </div>
                <div class="col-6 col-sm-4">
                    <label for="agenda-time" class="rf-label">Jam (Opsional)</label>
                    <input id="agenda-time" name="scheduled_time" type="time"
                        value="{{ old('agenda_form') === '1' ? old('scheduled_time') : '' }}"
                        class="form-control rf-input">
                </div>
            </div>

            <div class="rf-card p-3 mb-4">
                <label class="d-flex align-items-start gap-2 small mb-1" style="cursor: pointer;">
                    <input type="checkbox" name="sync_to_google" value="1"
                        @checked($hasGoogleConnection || old('sync_to_google'))
                        class="form-check-input mt-1">
                    <span>
                        <strong class="d-block text-dark">Sinkronkan ke Google Calendar</strong>
                        <span class="rf-text-muted">
                            @if ($hasGoogleConnection)
                                Akun Google Anda terhubung. Agenda ini akan otomatis dikirim ke Google Calendar utama.
                            @else
                                Akun Google belum terhubung. <a href="{{ route('settings.recall.edit') }}" class="rf-text-olive fw-semibold">Hubungkan di Pengaturan</a> agar tersinkron otomatis.
                            @endif
                        </span>
                    </span>
                </label>
            </div>

            <div class="d-flex flex-wrap gap-2 justify-content-end">
                <button type="button" data-close-agenda-modal class="rf-btn-secondary">Batal</button>
                <button type="submit" class="rf-btn-primary">Simpan Agenda</button>
            </div>
        </form>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function() {
                const modal = document.getElementById('modal-create-agenda');
                const titleInput = document.getElementById('agenda-title');

                if (!modal) return;

                document.querySelectorAll('[data-open-agenda-modal]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        modal.style.display = 'flex';
                        if (titleInput) titleInput.focus();
                    });
                });

                document.querySelectorAll('[data-close-agenda-modal]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        modal.style.display = 'none';
                    });
                });

                modal.addEventListener('click', (e) => {
                    if (e.target === modal) modal.style.display = 'none';
                });

                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && modal.style.display === 'flex') {
                        modal.style.display = 'none';
                    }
                });
            })();
        </script>
    @endpush
@endonce
