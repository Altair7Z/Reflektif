<x-admin-layout title="Log Audit Moderasi — Reflektif" activeMenu="audit">
    <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">Log Audit Moderasi</h1>
            <p class="rf-text-muted small mb-0">
                Catatan permanen seluruh tindakan moderasi konten dan akun pengguna (read-only).
            </p>
        </div>
        <a href="{{ route('moderation.reports.index') }}" class="rf-btn-secondary">
            Kembali ke Antrean
        </a>
    </header>

    @if (session('success'))
        <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
    @endif

    <div class="rf-card p-3 p-md-4 mb-3">
        <div class="table-responsive">
            <table class="table rf-table w-100 mb-0">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pelaku</th>
                        <th>Tindakan</th>
                        <th>Sasaran</th>
                        <th>Catatan</th>
                        <th>Laporan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($actions as $action)
                        <tr>
                            <td class="small rf-text-muted text-nowrap">
                                {{ $action->created_at?->translatedFormat('d M Y · H.i') }}
                            </td>
                            <td class="small fw-semibold">
                                {{ $action->actor?->name ?? 'Pelaku tidak tersedia' }}
                            </td>
                            <td>
                                <span class="rf-badge-neutral">
                                    {{ match ($action->action_type) {
                                        'hide_content' => 'Sembunyikan konten',
                                        'restore_content' => 'Pulihkan konten',
                                        'warn_user' => 'Peringatan',
                                        'restrict_user' => 'Pembatasan akun',
                                        'suspend_user' => 'Penangguhan',
                                        'ban_user' => 'Blokir permanen',
                                        default => $action->action_type,
                                    } }}
                                </span>
                                @if ($action->expires_at)
                                    <div class="rf-text-subtle small mt-1">
                                        s.d. {{ $action->expires_at->translatedFormat('d M Y') }}
                                    </div>
                                @endif
                            </td>
                            <td class="small">
                                @if ($action->targetUser)
                                    Akun: {{ $action->targetUser->name }} ({{ '@' . $action->targetUser->username }})
                                @elseif ($action->journalEntry)
                                    Jurnal: {{ \Illuminate\Support\Str::limit($action->journalEntry->title, 50) }}
                                @elseif ($action->comment)
                                    Komentar: {{ \Illuminate\Support\Str::limit($action->comment->body, 50) }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="small rf-text-muted">{{ $action->notes ?: '-' }}</td>
                            <td class="small">
                                @if ($action->report_id)
                                    <a href="{{ route('moderation.reports.show', $action->report_id) }}"
                                        class="fw-semibold rf-text-olive text-decoration-none">
                                        #R-{{ str_pad((string) $action->report_id, 4, '0', STR_PAD_LEFT) }}
                                    </a>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 rf-text-muted small">
                                Belum ada catatan log audit moderasi.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($actions->hasPages())
        <div class="mt-3">{{ $actions->links() }}</div>
    @endif
</x-admin-layout>
