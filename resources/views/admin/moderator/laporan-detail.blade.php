<x-admin-layout title="Tinjau Laporan #R-{{ str_pad((string) $report->id, 4, '0', STR_PAD_LEFT) }} — Reflektif" activeMenu="reports">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">
            Tinjau Laporan #R-{{ str_pad((string) $report->id, 4, '0', STR_PAD_LEFT) }}
        </h1>
        <p class="small rf-text-muted mb-0">
            <a href="{{ route('moderation.reports.index') }}" class="rf-text-muted text-decoration-underline">Ruang Moderasi</a>
            /
            {{ $report->assigned_moderator_id === auth()->id() ? 'Ditugaskan kepadamu' : 'Laporan tersedia' }}
            &middot; {{ $report->journal_entry_id ? 'Jurnal' : 'Komentar' }}
        </p>
    </header>

    <x-report-detail-panel :report="$report" :moderators="collect()" :isAdmin="false" />
</x-admin-layout>
