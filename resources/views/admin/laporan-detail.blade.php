<x-admin-layout title="Detail Laporan #R-{{ str_pad((string) $report->id, 4, '0', STR_PAD_LEFT) }} — Reflektif" activeMenu="reports">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">
            Detail Laporan #R-{{ str_pad((string) $report->id, 4, '0', STR_PAD_LEFT) }}
        </h1>
        <p class="small rf-text-muted mb-0">
            <a href="{{ route('moderation.reports.index') }}" class="rf-text-muted text-decoration-underline">Laporan</a>
            /
            {{ $report->journal_entry_id ? 'Jurnal' : 'Komentar' }} &middot; {{ $report->reason }}
        </p>
    </header>

    <x-report-detail-panel :report="$report" :moderators="$moderators" :isAdmin="true" />
</x-admin-layout>
