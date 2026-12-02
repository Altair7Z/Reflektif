@props([
    'dailyAgendas' => collect(),
    'weeklyAgendas' => collect(),
    'hasGoogleConnection' => false,
    'heading' => 'Agenda',
])

<section aria-labelledby="agenda-sidebar-heading">
    <div class="d-flex align-items-center justify-content-between mb-2">
        <div class="d-flex align-items-center gap-2">
            <h2 id="agenda-sidebar-heading" class="h6 fw-bold mb-0">{{ $heading }}</h2>
            @if ($hasGoogleConnection)
                <span class="rf-badge-olive" style="font-size: 0.68rem;">Calendar</span>
            @endif
        </div>
        <button type="button" data-open-agenda-modal
            class="btn btn-link p-0 small fw-semibold rf-text-olive text-decoration-none">
            + Create
        </button>
    </div>

    {{-- Bagian HARI INI --}}
    <div class="rf-text-subtle fw-semibold mb-1" style="font-size: 0.72rem; letter-spacing: 0.04em;">
        HARI INI
    </div>
    <ul class="list-unstyled small mb-3 d-flex flex-column gap-2">
        @forelse ($dailyAgendas as $agenda)
            <li class="rf-card px-2.5 py-2 d-flex align-items-start justify-content-between gap-2">
                <div class="d-flex align-items-start gap-2 min-w-0">
                    <button type="submit" form="agenda-toggle-form-{{ $agenda->id }}"
                        title="{{ $agenda->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}"
                        aria-label="Ubah status {{ $agenda->title }}"
                        class="btn p-0 border rounded-1 d-inline-flex align-items-center justify-content-center flex-shrink-0 mt-1"
                        style="width: 16px; height: 16px; background-color: {{ $agenda->is_completed ? 'var(--rf-btn-primary)' : 'var(--rf-surface)' }}; border-color: var(--rf-olive) !important;">
                        @if ($agenda->is_completed)
                            <span style="font-size: 0.65rem; color: #fff; line-height: 1;">&#10003;</span>
                        @endif
                    </button>
                    <div class="min-w-0">
                        <div class="text-truncate fw-medium {{ $agenda->is_completed ? 'text-decoration-line-through rf-text-subtle' : 'text-dark' }}">
                            {{ $agenda->title }}
                        </div>
                        @if ($agenda->scheduled_time || $agenda->scheduled_date)
                            <div class="rf-text-subtle" style="font-size: 0.72rem;">
                                @if ($agenda->scheduled_time)
                                    {{ str_replace(':', '.', substr((string) $agenda->scheduled_time, 0, 5)) }} WIB
                                @endif
                                @if ($agenda->scheduled_date)
                                    {{ $agenda->scheduled_time ? ' · ' : '' }}{{ $agenda->scheduled_date->locale('id')->translatedFormat('d M Y') }}
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                    @if ($agenda->google_sync_status === 'synced')
                        <span class="rf-badge-olive" style="font-size: 0.65rem;" title="Tersinkron ke Google Calendar">GCal</span>
                    @elseif ($hasGoogleConnection)
                        <button type="submit" form="agenda-sync-form-{{ $agenda->id }}"
                            class="btn btn-link p-0 rf-text-olive text-decoration-none"
                            style="font-size: 0.7rem;" title="Sinkronkan ke Google Calendar">
                            Sync
                        </button>
                    @endif
                    <button type="submit" form="agenda-destroy-form-{{ $agenda->id }}"
                        aria-label="Hapus {{ $agenda->title }}"
                        class="btn btn-link p-0 text-danger text-decoration-none ms-1"
                        style="font-size: 0.78rem;" title="Hapus agenda">
                        &times;
                    </button>
                </div>
            </li>
        @empty
            <li class="rf-text-subtle small">Belum ada agenda hari ini.</li>
        @endforelse
    </ul>

    {{-- Bagian MINGGUAN --}}
    <div class="rf-text-subtle fw-semibold mb-1" style="font-size: 0.72rem; letter-spacing: 0.04em;">
        MINGGUAN
    </div>
    <ul class="list-unstyled small mb-0 d-flex flex-column gap-2">
        @forelse ($weeklyAgendas as $agenda)
            <li class="rf-card px-2.5 py-2 d-flex align-items-start justify-content-between gap-2">
                <div class="d-flex align-items-start gap-2 min-w-0">
                    <button type="submit" form="agenda-toggle-form-{{ $agenda->id }}"
                        title="{{ $agenda->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}"
                        aria-label="Ubah status {{ $agenda->title }}"
                        class="btn p-0 border rounded-1 d-inline-flex align-items-center justify-content-center flex-shrink-0 mt-1"
                        style="width: 16px; height: 16px; background-color: {{ $agenda->is_completed ? 'var(--rf-btn-primary)' : 'var(--rf-surface)' }}; border-color: var(--rf-olive) !important;">
                        @if ($agenda->is_completed)
                            <span style="font-size: 0.65rem; color: #fff; line-height: 1;">&#10003;</span>
                        @endif
                    </button>
                    <div class="min-w-0">
                        <div class="text-truncate fw-medium {{ $agenda->is_completed ? 'text-decoration-line-through rf-text-subtle' : 'text-dark' }}">
                            {{ $agenda->title }}
                        </div>
                        @if ($agenda->scheduled_date || $agenda->scheduled_time)
                            <div class="rf-text-subtle" style="font-size: 0.72rem;">
                                @if ($agenda->scheduled_date)
                                    {{ $agenda->scheduled_date->locale('id')->translatedFormat('d M Y') }}
                                @endif
                                @if ($agenda->scheduled_time)
                                    {{ $agenda->scheduled_date ? ' · ' : '' }}{{ str_replace(':', '.', substr((string) $agenda->scheduled_time, 0, 5)) }} WIB
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                    @if ($agenda->google_sync_status === 'synced')
                        <span class="rf-badge-olive" style="font-size: 0.65rem;" title="Tersinkron ke Google Calendar">GCal</span>
                    @elseif ($hasGoogleConnection)
                        <button type="submit" form="agenda-sync-form-{{ $agenda->id }}"
                            class="btn btn-link p-0 rf-text-olive text-decoration-none"
                            style="font-size: 0.7rem;" title="Sinkronkan ke Google Calendar">
                            Sync
                        </button>
                    @endif
                    <button type="submit" form="agenda-destroy-form-{{ $agenda->id }}"
                        aria-label="Hapus {{ $agenda->title }}"
                        class="btn btn-link p-0 text-danger text-decoration-none ms-1"
                        style="font-size: 0.78rem;" title="Hapus agenda">
                        &times;
                    </button>
                </div>
            </li>
        @empty
            <li class="rf-text-subtle small">Belum ada agenda mingguan.</li>
        @endforelse
    </ul>
</section>
