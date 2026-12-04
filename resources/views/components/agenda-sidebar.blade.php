@props([
    'dailyAgendas' => collect(),
    'weeklyAgendas' => collect(),
    'hasGoogleConnection' => false,
    'heading' => 'Agenda',
])

@php
    $agendaSections = [
        [
            'label' => 'HARI INI',
            'items' => $dailyAgendas,
            'empty' => 'Belum ada agenda hari ini.',
            'timeFirst' => true,
            'listMargin' => 'mb-3',
        ],
        [
            'label' => 'MINGGUAN',
            'items' => $weeklyAgendas,
            'empty' => 'Belum ada agenda mingguan.',
            'timeFirst' => false,
            'listMargin' => 'mb-0',
        ],
    ];
@endphp

<section aria-labelledby="agenda-sidebar-heading">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <h2 id="agenda-sidebar-heading" class="h6 fw-bold mb-0">{{ $heading }}</h2>
            @if ($hasGoogleConnection)
                <span class="rf-badge-olive" style="font-size: 0.68rem;">Calendar</span>
            @endif
        </div>
        <button type="button" data-open-agenda-modal
            class="btn btn-link p-0 small fw-semibold rf-text-olive text-decoration-none flex-shrink-0">
            + Create
        </button>
    </div>

    @foreach ($agendaSections as $section)
        <div class="rf-text-subtle fw-semibold mb-2" style="font-size: 0.72rem; letter-spacing: 0.04em;">
            {{ $section['label'] }}
        </div>
        <ul class="list-unstyled small {{ $section['listMargin'] }} d-flex flex-column gap-2">
            @forelse ($section['items'] as $agenda)
                @php
                    $formattedTime = $agenda->scheduled_time
                        ? str_replace(':', '.', substr((string) $agenda->scheduled_time, 0, 5)).' WIB'
                        : null;
                    $formattedDate = $agenda->scheduled_date
                        ? $agenda->scheduled_date->locale('id')->translatedFormat('d M Y')
                        : null;
                    $scheduleParts = array_values(array_filter(
                        $section['timeFirst'] ? [$formattedTime, $formattedDate] : [$formattedDate, $formattedTime]
                    ));
                @endphp
                <li class="rf-card px-3 py-2 d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-start gap-2 min-w-0 flex-grow-1">
                        <button type="submit" form="agenda-toggle-form-{{ $agenda->id }}"
                            title="{{ $agenda->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}"
                            aria-label="Ubah status {{ $agenda->title }}"
                            class="btn p-0 border rounded-1 d-inline-flex align-items-center justify-content-center flex-shrink-0"
                            style="width: 16px; height: 16px; margin-top: 2px; background-color: {{ $agenda->is_completed ? 'var(--rf-btn-primary)' : 'var(--rf-surface)' }}; border-color: var(--rf-olive) !important;">
                            @if ($agenda->is_completed)
                                <span style="font-size: 0.65rem; color: #fff; line-height: 1;">&#10003;</span>
                            @endif
                        </button>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-medium lh-sm text-break {{ $agenda->is_completed ? 'text-decoration-line-through rf-text-subtle' : 'text-dark' }}">
                                {{ $agenda->title }}
                            </div>
                            @if ($scheduleParts !== [])
                                <div class="rf-text-subtle mt-1" style="font-size: 0.72rem; line-height: 1.25;">
                                    {{ implode(' · ', $scheduleParts) }}
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        @if ($agenda->google_sync_status === 'synced')
                            <span class="rf-badge-olive" style="font-size: 0.65rem; padding: 0.2rem 0.45rem; line-height: 1.1;"
                                title="Tersinkron ke Google Calendar">GCal</span>
                        @elseif ($hasGoogleConnection)
                            <button type="submit" form="agenda-sync-form-{{ $agenda->id }}"
                                class="btn btn-link p-0 fw-semibold rf-text-olive text-decoration-none"
                                style="font-size: 0.72rem;" title="Sinkronkan ke Google Calendar">
                                Sync
                            </button>
                        @endif
                        <button type="submit" form="agenda-destroy-form-{{ $agenda->id }}"
                            aria-label="Hapus {{ $agenda->title }}"
                            class="btn btn-link p-0 text-danger text-decoration-none d-inline-flex align-items-center justify-content-center"
                            style="width: 22px; height: 22px; font-size: 1rem; line-height: 1;" title="Hapus agenda">
                            &times;
                        </button>
                    </div>
                </li>
            @empty
                <li class="rf-text-subtle small">{{ $section['empty'] }}</li>
            @endforelse
        </ul>
    @endforeach
</section>
