@php
    $defaultSuspensionExpiry = now()->addDays(7);
    $selectedRoleIds = array_map('intval', (array) old('role_ids', $managedUser->roles->modelKeys()));
    $statusLabel = match ($managedUser->account_status) {
        'restricted' => 'Dibatasi',
        'suspended' => 'Ditangguhkan',
        'banned' => 'Diblokir permanen',
        default => 'Aktif',
    };
@endphp

<x-admin-layout title="Detail Pengguna — Reflektif" activeMenu="users">
    <header class="mb-4">
        <h1 class="h2 fw-bold mb-1">Detail Akun</h1>
        <p class="small rf-text-muted mb-0">
            <a class="rf-text-muted text-decoration-underline" href="{{ route('admin.users.index') }}">Pengguna</a>
            /
            {{ $managedUser->name }}
        </p>
    </header>

    @if (session('success'))
        <div class="rf-alert-success small mb-4" role="status" aria-live="polite">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="rf-alert-danger small mb-4" role="alert">
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-6">
            <article class="rf-card-soft p-4 h-100">
                <h2 class="h4 fw-bold mb-2">{{ $managedUser->name }}</h2>
                <p class="small rf-text-muted lh-base mb-3">
                    #U-{{ str_pad((string) $managedUser->id, 4, '0', STR_PAD_LEFT) }} &middot; {{ $managedUser->email }}<br>
                    Bergabung {{ $managedUser->created_at?->translatedFormat('d M Y') }} &middot;
                    Peran: {{ $managedUser->roles->pluck('name')->map(fn ($role) => ucfirst($role))->implode(', ') ?: 'Belum ditetapkan' }}
                </p>
                <span class="rf-badge-olive">
                    {{ $statusLabel }}@if ($managedUser->account_status === 'suspended' && $managedUser->suspended_until) hingga {{ $managedUser->suspended_until->translatedFormat('d M Y') }}@endif
                </span>
            </article>
        </div>

        <div class="col-12 col-xl-6">
            <article class="rf-card-soft p-4 h-100">
                <h2 class="h6 fw-bold mb-2">Detail pembatasan</h2>
                @if ($managedUser->account_status === 'restricted')
                    <p class="small rf-text-muted lh-base mb-2">
                        Akun tidak dapat menulis komentar atau menerbitkan jurnal komunitas. Jurnal pribadi tetap dapat diakses pemilik.
                    </p>
                @elseif ($managedUser->account_status === 'suspended')
                    <p class="small rf-text-muted lh-base mb-2">
                        Akun tidak dapat masuk selama masa penangguhan{{ $managedUser->suspended_until ? ' hingga ' . $managedUser->suspended_until->translatedFormat('d M Y') : ' tanpa batas waktu' }}.
                    </p>
                @elseif ($managedUser->account_status === 'banned')
                    <p class="small rf-text-muted lh-base mb-2">Akun diblokir permanen dan tidak dapat masuk.</p>
                @else
                    <p class="small rf-text-muted lh-base mb-2">Tidak ada pembatasan akun yang sedang berlaku.</p>
                @endif

                @if ($managedUser->moderationActionsReceived->isNotEmpty())
                    @php($latestAction = $managedUser->moderationActionsReceived->first())
                    <p class="rf-text-subtle small mb-0">
                        Alasan: {{ $latestAction->notes ?: 'Tidak ada catatan' }}
                        &middot; {{ $latestAction->actor?->name ?? 'Pelaku tidak tersedia' }}
                        &middot; {{ $latestAction->created_at?->translatedFormat('d M Y') }}
                    </p>
                @endif
            </article>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-6">
            <article class="rf-card-soft p-4 h-100">
                <h2 class="h5 fw-bold mb-3">Peran &amp; hak akses</h2>
                <form id="role-update-form" action="{{ route('admin.users.roles.update', $managedUser) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <fieldset class="mb-3">
                        <legend class="small fw-semibold mb-1">Peran yang dapat diberikan</legend>
                        <p class="rf-text-muted small mb-3">Pilih peran yang ingin dipertahankan pada akun ini.</p>
                        <div class="row g-2">
                            @foreach ($masterRoles as $role)
                                <div class="col-12 col-sm-6">
                                    <label class="rf-card d-flex align-items-center gap-2 px-3 py-2 small" style="cursor: pointer;">
                                        <input class="form-check-input m-0" type="checkbox" name="role_ids[]"
                                            value="{{ $role->id }}" @checked(in_array((int) $role->id, $selectedRoleIds, true))>
                                        <span>{{ ucfirst($role->name) }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="rf-btn-primary">Tetapkan Peran</button>
                        <button type="button" class="rf-btn-secondary"
                            data-confirm-form="role-update-form"
                            data-modal-title="Cabut peran dari akun ini?"
                            data-modal-description="Peran yang tidak dipilih akan dicabut. Perubahan akan langsung dicatat pada akun."
                            data-confirm-label="Ya, Cabut Peran">
                            Cabut Peran
                        </button>
                    </div>
                    <p class="rf-text-muted small mt-3 mb-0">Pencabutan peran memerlukan konfirmasi.</p>
                </form>
            </article>
        </div>

        <div class="col-12 col-xl-6">
            <article class="rf-card-soft p-4 h-100">
                <h2 class="h5 fw-bold mb-3">Tindakan akun</h2>
                @if ($managedUser->id !== auth()->id())
                    <form id="account-action-form" action="{{ route('moderation.actions.store') }}" method="POST">
                        @csrf
                        <input id="account-action-type" type="hidden" name="action_type" value="">
                        <input type="hidden" name="target_user_id" value="{{ $managedUser->id }}">
                        <input type="hidden" name="redirect_to" value="admin.users.show">
                        <input id="account-action-expiry" type="hidden" name="expires_at"
                            value="{{ $defaultSuspensionExpiry->format('Y-m-d\TH:i') }}" disabled>

                        <div class="mb-3">
                            <label class="rf-label" for="account-action-notes">Alasan tindakan *</label>
                            <textarea id="account-action-notes" name="notes" rows="3"
                                placeholder="Pilih alasan atau tuliskan konteks..." required
                                class="form-control rf-input">{{ old('notes') }}</textarea>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="rf-btn-secondary"
                                data-confirm-form="account-action-form"
                                data-action-input="account-action-type"
                                data-action-value="warn_user"
                                data-expiry-input="account-action-expiry"
                                data-enable-expiry="0"
                                data-modal-title="Kirim peringatan ke {{ $managedUser->name }}?"
                                data-modal-description="Peringatan resmi akan dicatat dalam riwayat moderasi akun."
                                data-confirm-label="Ya, Beri Peringatan">
                                Beri Peringatan
                            </button>

                            <button type="button" class="rf-btn-secondary"
                                data-confirm-form="account-action-form"
                                data-action-input="account-action-type"
                                data-action-value="restrict_user"
                                data-expiry-input="account-action-expiry"
                                data-enable-expiry="0"
                                data-modal-title="Batasi akun {{ $managedUser->name }}?"
                                data-modal-description="Akun ini tidak dapat menulis komentar atau menerbitkan jurnal komunitas. Tindakan akan dicatat dalam riwayat akun."
                                data-confirm-label="Ya, Batasi Akun">
                                Batasi Akun
                            </button>

                            <button type="button" class="rf-btn-secondary"
                                data-confirm-form="account-action-form"
                                data-action-input="account-action-type"
                                data-action-value="suspend_user"
                                data-expiry-input="account-action-expiry"
                                data-enable-expiry="1"
                                data-modal-title="Tangguhkan akun {{ $managedUser->name }}?"
                                data-modal-description="Akun #U-{{ $managedUser->id }} akan ditangguhkan selama 7 hari hingga {{ $defaultSuspensionExpiry->translatedFormat('d M Y') }}. Pengguna tidak dapat masuk selama periode ini."
                                data-confirm-label="Ya, Tangguhkan">
                                Tangguhkan
                            </button>

                            <button type="button" class="rf-btn-danger"
                                data-confirm-form="account-action-form"
                                data-action-input="account-action-type"
                                data-action-value="ban_user"
                                data-expiry-input="account-action-expiry"
                                data-enable-expiry="0"
                                data-confirm-danger="1"
                                data-modal-title="Blokir permanen akun {{ $managedUser->name }}?"
                                data-modal-description="Akun tidak dapat masuk kembali. Tindakan ini dicatat dalam log audit permanen."
                                data-confirm-label="Ya, Blokir Permanen">
                                Blokir Permanen
                            </button>
                        </div>
                    </form>
                @else
                    <p class="rf-text-muted small mb-0">
                        Admin tidak dapat menjatuhkan tindakan moderasi pada akunnya sendiri.
                    </p>
                @endif
            </article>
        </div>
    </div>

    <section class="rf-card-soft p-4" aria-labelledby="account-history-heading">
        <h2 id="account-history-heading" class="h6 fw-bold mb-3">Riwayat akun</h2>
        @forelse ($managedUser->moderationActionsReceived as $action)
            <p class="small rf-text-muted mb-2">
                {{ $action->created_at?->translatedFormat('d M Y · H.i') }}
                &middot; {{ $action->actor?->name ?? 'Pelaku tidak tersedia' }}
                &middot;
                {{ match ($action->action_type) {
                    'warn_user' => 'Peringatan',
                    'restrict_user' => 'Pembatasan',
                    'suspend_user' => 'Penangguhan',
                    'ban_user' => 'Pemblokiran permanen',
                    default => 'Tindakan moderasi',
                } }}
                @if ($action->expires_at)
                    sampai {{ $action->expires_at->translatedFormat('d M Y') }}
                @endif
                @if ($action->notes)
                    &mdash; {{ $action->notes }}
                @endif
            </p>
        @empty
            <p class="rf-text-muted small mb-0">Belum ada tindakan moderasi yang tercatat untuk akun ini.</p>
        @endforelse
    </section>

    <x-confirm-modal />
</x-admin-layout>
