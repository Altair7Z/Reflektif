<x-admin-layout title="Ringkasan Operasional — Reflektif" activeMenu="dashboard">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Ringkasan Operasional</h1>
        <p class="rf-text-muted small mb-0">
            Data agregat &middot; {{ now('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y · H.i') }} WIB
        </p>
    </header>

    {{-- Baris KPI Pengguna & Konten --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Total pengguna</div>
                <div class="h3 fw-bold mb-0 mt-1">{{ number_format($stats['total_users']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Aktif</div>
                <div class="h3 fw-bold mb-0 mt-1">{{ number_format($extraStats['active_users']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Dibatasi</div>
                <div class="h3 fw-bold mb-0 mt-1">{{ number_format($extraStats['restricted_users']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Ditangguhkan</div>
                <div class="h3 fw-bold mb-0 mt-1">{{ number_format($extraStats['suspended_users']) }}</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Total jurnal</div>
                <div class="h3 fw-bold mb-0 mt-1">{{ number_format($stats['total_journals']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Komentar komunitas</div>
                <div class="h3 fw-bold mb-0 mt-1">{{ number_format($extraStats['total_comments']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Laporan tertunda</div>
                <div class="h3 fw-bold rf-text-olive mb-0 mt-1">
                    {{ number_format($stats['pending_reports'] + $stats['in_review_reports']) }}
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="rf-card-soft p-3 h-100">
                <div class="small rf-text-muted">Tindakan hari ini</div>
                <div class="h3 fw-bold mb-0 mt-1">{{ number_format($extraStats['actions_today']) }}</div>
            </div>
        </div>
    </div>

    {{-- Grafik & Aktivitas Moderasi --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-8">
            <div class="rf-card-soft p-4 h-100">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 fw-bold mb-0">Laporan diselesaikan &middot; 7 hari terakhir</h2>
                    <span class="small rf-text-muted">
                        Disembunyikan: {{ $stats['hidden_journals'] }} jurnal &middot; {{ $stats['hidden_comments'] }} komentar
                    </span>
                </div>
                <div style="height: 220px;">
                    <canvas id="resolvedReportsChart" aria-label="Grafik laporan diselesaikan 7 hari terakhir"></canvas>
                </div>
                <p class="rf-text-muted small mb-0 mt-3">
                    {{ $resolvedChart['total'] }} laporan selesai dalam 7 hari terakhir.
                </p>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="rf-card-soft p-4 h-100 d-flex flex-column justify-content-between">
                <div>
                    <h2 class="h6 fw-bold mb-3">Aktivitas moderasi</h2>
                    <div class="d-flex flex-column gap-3">
                        @forelse ($recentActions as $action)
                            <div class="small border-bottom rf-border-divider pb-2">
                                <div class="rf-text-muted">
                                    {{ $action->created_at?->format('H.i') }} &middot;
                                    <span class="fw-semibold text-dark">{{ $action->actor?->name ?? 'Moderator' }}</span>
                                </div>
                                <div>
                                    {{ match ($action->action_type) {
                                        'hide_content' => 'Konten disembunyikan',
                                        'restore_content' => 'Konten dipulihkan',
                                        'warn_user' => 'Peringatan dikirim',
                                        'restrict_user' => 'Akun dibatasi',
                                        'suspend_user' => 'Akun ditangguhkan',
                                        'ban_user' => 'Akun diblokir',
                                        default => 'Tindakan moderasi',
                                    } }}
                                    @if ($action->report_id)
                                        &middot; #R-{{ str_pad((string) $action->report_id, 4, '0', STR_PAD_LEFT) }}
                                    @elseif ($action->target_user_id)
                                        &middot; #U-{{ str_pad((string) $action->target_user_id, 4, '0', STR_PAD_LEFT) }}
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="rf-text-muted small mb-0">Belum ada aktivitas moderasi tercatat.</p>
                        @endforelse
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <a href="{{ route('moderation.reports.index') }}" class="rf-btn-secondary">Lihat Antrean</a>
                    <a href="{{ route('moderation.actions.index') }}" class="rf-btn-outline-olive">Log Audit</a>
                </div>
            </div>
        </div>
    </div>

    <div class="rf-card-soft p-4 mb-3">
        <h2 class="h6 fw-bold mb-3">Distribusi Status Laporan</h2>
        <div class="row g-3 text-center">
            @foreach ($reportStatusChart['labels'] as $idx => $label)
                <div class="col-6 col-sm-3">
                    <div class="rf-card p-3">
                        <div class="rf-text-muted small">{{ $label }}</div>
                        <div class="h4 fw-bold mb-0 mt-1">{{ $reportStatusChart['series'][$idx] ?? 0 }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <p class="rf-text-subtle small mb-0">Statistik agregat tidak menampilkan isi jurnal pribadi.</p>

    @push('scripts')
        <script>
            (function() {
                const canvas = document.getElementById('resolvedReportsChart');
                if (!canvas || typeof Chart === 'undefined') return;

                new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: @json($resolvedChart['labels']),
                        datasets: [{
                            label: 'Laporan selesai',
                            data: @json($resolvedChart['series']),
                            backgroundColor: '#BEC570',
                            borderColor: '#838F00',
                            borderWidth: 1,
                            borderRadius: 4,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { precision: 0, color: '#666459' },
                                grid: { color: '#E8E4D5' }
                            },
                            x: {
                                ticks: { color: '#666459' },
                                grid: { display: false }
                            }
                        }
                    }
                });
            })();
        </script>
    @endpush
</x-admin-layout>
