@extends('layout.app')

@section('title', 'Pengaturan Akun — Reflektif')

@php
    $allowedTabs = ['profil', 'keamanan', 'calendar', 'privasi'];
    $hasPasswordError = $errors->hasAny(['current_password', 'password', 'password_confirmation']);
    $hasGoogleError = $errors->has('google');
    $requestedTab = session('settings_tab') ?? ($activeTab ?? request()->query('tab'));
    $defaultTab = $hasPasswordError
        ? 'keamanan'
        : ($hasGoogleError
            ? 'calendar'
            : (in_array($requestedTab, $allowedTabs, true) ? $requestedTab : 'profil'));
@endphp

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="rf-alert-danger small mb-4" role="alert">
                <p class="fw-semibold mb-1">Perubahan belum dapat disimpan:</p>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-5">
            {{-- Sidebar Navigasi Pengaturan --}}
            <aside class="col-12 col-md-3">
                <h1 class="h5 fw-bold mb-3">Pengaturan</h1>
                <nav class="d-flex flex-column gap-1" aria-label="Menu pengaturan">
                    <button type="button" data-settings-tab="profil"
                        class="rf-sidebar-link border-0 bg-transparent text-start w-100 {{ $defaultTab === 'profil' ? 'active' : '' }}">
                        Profil Publik
                    </button>
                    <button type="button" data-settings-tab="keamanan"
                        class="rf-sidebar-link border-0 bg-transparent text-start w-100 {{ $defaultTab === 'keamanan' ? 'active' : '' }}">
                        Keamanan Akun
                    </button>
                    <button type="button" data-settings-tab="calendar"
                        class="rf-sidebar-link border-0 bg-transparent text-start w-100 {{ $defaultTab === 'calendar' ? 'active' : '' }}">
                        Integrasi Calendar
                    </button>
                    <button type="button" data-settings-tab="privasi"
                        class="rf-sidebar-link border-0 bg-transparent text-start w-100 {{ $defaultTab === 'privasi' ? 'active' : '' }}">
                        Privasi &amp; AI
                    </button>
                </nav>
            </aside>

            {{-- Konten Utama Pengaturan --}}
            <div class="col-12 col-md-9 border-start-md ps-md-5 rf-border-divider">
                {{-- Tab: Profil Publik & Recall --}}
                <section id="tab-profil" data-settings-panel="profil"
                    style="{{ $defaultTab === 'profil' ? 'display: block;' : 'display: none;' }}">
                    <div class="border-bottom rf-border-divider pb-3 mb-4">
                        <h2 class="h3 fw-bold mb-1">Profil Publik</h2>
                        <p class="rf-text-muted small mb-0">
                            Kelola informasi yang ditampilkan pada halaman profil publik Anda
                        </p>
                    </div>

                    <div class="d-flex align-items-center gap-3 mb-4">
                        <x-user-avatar id="settings-avatar-preview" :user="$user" :size="68" extra-class="fs-4" />
                        <div class="small rf-text-muted">
                            <div class="fw-bold text-dark">{{ $user->name }}</div>
                            <div>{{ '@' . $user->username }}</div>
                        </div>
                    </div>

                    <form action="{{ route('settings.recall.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="settings-avatar" class="rf-label">Foto Profil</label>
                            <input id="settings-avatar" name="avatar" type="file"
                                accept="image/jpeg,image/png,image/webp" class="form-control rf-input">
                            <div class="form-text rf-text-muted">
                                Format JPG, JPEG, PNG, atau WEBP. Ukuran maksimal 2 MB.
                            </div>
                            @if ($user->avatar)
                                <label class="d-inline-flex align-items-center gap-2 small mt-2" style="cursor: pointer;">
                                    <input type="checkbox" name="remove_avatar" value="1" class="form-check-input m-0">
                                    <span>Hapus foto profil saat ini</span>
                                </label>
                            @endif
                        </div>

                        <div class="mb-3">
                            <label for="settings-name" class="rf-label">Nama Lengkap</label>
                            <input id="settings-name" name="name" type="text" required minlength="3" maxlength="100"
                                value="{{ old('name', $user->name) }}" class="form-control rf-input">
                        </div>

                        <div class="mb-3">
                            <label for="settings-username" class="rf-label">Username (@handle)</label>
                            <input id="settings-username" name="username" type="text" required minlength="3" maxlength="50"
                                value="{{ old('username', $user->username) }}" class="form-control rf-input">
                        </div>

                        <div class="mb-4">
                            <label for="settings-bio" class="rf-label">Bio Singkat</label>
                            <textarea id="settings-bio" name="bio" rows="3"
                                class="form-control rf-input"
                                placeholder="Ceritakan sedikit tentang dirimu...">{{ old('bio', $user->bio) }}</textarea>
                        </div>

                        <hr class="my-4 rf-border-divider opacity-100">

                        <div class="mb-4">
                            <h3 class="h6 fw-bold mb-1">Pengingat jurnal lama (Journal Recall)</h3>
                            <p class="rf-text-muted small mb-3">
                                Kontrol tampilan pengingat jurnal berusia 30 hari di beranda member.
                            </p>

                            <div class="rf-card p-3">
                                <input type="hidden" name="journal_recall_notifications_enabled" value="0">
                                <label class="d-flex align-items-center gap-2 small fw-semibold mb-2"
                                    style="cursor: pointer;">
                                    <input type="checkbox" name="journal_recall_notifications_enabled" value="1"
                                        @checked((bool) old('journal_recall_notifications_enabled', $user->journal_recall_notifications_enabled))
                                        class="form-check-input m-0">
                                    <span>
                                        {{ $user->journal_recall_notifications_enabled ? 'Aktif · Pengingat ditampilkan' : 'Nonaktif · Pengingat disembunyikan' }}
                                    </span>
                                </label>
                                <p class="rf-text-muted small mb-0">
                                    Jika dinonaktifkan, pengingat di beranda disembunyikan. Journal Recall tetap tersedia saat kamu membuka jurnal lama secara manual.
                                </p>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="rf-btn-primary">Simpan Perubahan</button>
                            <a href="{{ route('dashboard') }}" class="rf-btn-secondary">Batalkan</a>
                        </div>
                    </form>
                </section>

                {{-- Tab: Keamanan Akun (Ubah Password) --}}
                <section id="tab-keamanan" data-settings-panel="keamanan"
                    style="{{ $defaultTab === 'keamanan' ? 'display: block;' : 'display: none;' }}">
                    <div class="border-bottom rf-border-divider pb-3 mb-4">
                        <h2 class="h3 fw-bold mb-1">Keamanan Akun</h2>
                        <p class="rf-text-muted small mb-0">
                            Perbarui kata sandi akun Anda secara berkala untuk menjaga privasi catatan.
                        </p>
                    </div>

                    <form action="{{ route('settings.password.update') }}" method="POST" style="max-width: 520px;">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="current_password" class="rf-label">Password Saat Ini</label>
                            <input id="current_password" name="current_password" type="password" required
                                autocomplete="current-password" class="form-control rf-input">
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="rf-label">Password Baru</label>
                            <input id="new_password" name="password" type="password" required
                                autocomplete="new-password" class="form-control rf-input">
                        </div>

                        <div class="mb-4">
                            <label for="new_password_confirmation" class="rf-label">Konfirmasi Password Baru</label>
                            <input id="new_password_confirmation" name="password_confirmation" type="password" required
                                autocomplete="new-password" class="form-control rf-input">
                        </div>

                        <button type="submit" class="rf-btn-primary">Perbarui Password</button>
                    </form>
                </section>

                {{-- Tab: Integrasi Google Calendar --}}
                <section id="tab-calendar" data-settings-panel="calendar"
                    style="{{ $defaultTab === 'calendar' ? 'display: block;' : 'display: none;' }}">
                    <div class="border-bottom rf-border-divider pb-3 mb-4">
                        <h2 class="h3 fw-bold mb-1">Google Calendar Integration</h2>
                        <p class="rf-text-muted small mb-0">
                            Hubungkan Reflektif dengan Google Calendar agar Agenda Hari Ini dan Mingguan Anda dapat disinkronkan secara otomatis melalui Google OAuth terenkripsi.
                        </p>
                    </div>

                    <div class="rf-card p-4">
                        @if ($googleConnection)
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <div>
                                    <span class="rf-badge-olive mb-2">Terhubung</span>
                                    <h3 class="h6 fw-bold mb-1">Akun Google Terhubung</h3>
                                    <p class="rf-text-muted small mb-0">
                                        Terhubung sejak {{ $googleConnection->created_at?->translatedFormat('d M Y, H.i') }}
                                        @if ($googleConnection->expires_at)
                                            &middot; Pembaruan sesi hingga {{ $googleConnection->expires_at->translatedFormat('d M Y, H.i') }}
                                        @endif
                                    </p>
                                </div>
                                <form action="{{ route('settings.google.redirect') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="rf-btn-secondary">Hubungkan Ulang</button>
                                </form>
                            </div>
                        @else
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <div>
                                    <span class="rf-badge-neutral mb-2">Belum Terhubung</span>
                                    <h3 class="h6 fw-bold mb-1">Hubungkan Akun Google</h3>
                                    <p class="rf-text-muted small mb-0">
                                        Token akses disimpan terenkripsi di server dan tidak pernah ditampilkan ke antarmuka.
                                    </p>
                                </div>
                                <form action="{{ route('settings.google.redirect') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="rf-btn-primary">Hubungkan Google</button>
                                </form>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Tab: Privasi & AI --}}
                <section id="tab-privasi" data-settings-panel="privasi"
                    style="{{ $defaultTab === 'privasi' ? 'display: block;' : 'display: none;' }}">
                    <div class="border-bottom rf-border-divider pb-3 mb-4">
                        <h2 class="h3 fw-bold mb-1">Privasi &amp; Layanan AI</h2>
                        <p class="rf-text-muted small mb-0">
                            Kontrol bagaimana jurnal terenkripsi dan interaksi AI ditangani di Reflektif.
                        </p>
                    </div>

                    <div class="rf-card p-4 mb-3">
                        <h3 class="h6 fw-bold mb-2">Persetujuan Eksplisit per Permintaan</h3>
                        <p class="rf-text-muted small mb-0 lh-base">
                            Isi jurnal pribadi Anda terenkripsi saat disimpan. Membuka halaman beranda atau Journal Recall tidak
                            pernah mengirimkan teks jurnal ke AI secara otomatis. Pengiriman ke AI hanya terjadi ketika Anda mencentang
                            kotak persetujuan saat meminta Ringkasan Recall (maksimal 5x/hari) atau AI Socratic Partner (maksimal 10x/hari).
                        </p>
                    </div>

                    <a href="{{ route('journals.recall.index') }}" class="rf-btn-outline-olive">
                        Buka Daftar Journal Recall
                    </a>
                </section>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script>
        (function() {
            const tabButtons = document.querySelectorAll('[data-settings-tab]');
            const panels = document.querySelectorAll('[data-settings-panel]');

            tabButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const target = btn.getAttribute('data-settings-tab');
                    tabButtons.forEach((b) => b.classList.remove('active'));
                    btn.classList.add('active');

                    panels.forEach((panel) => {
                        panel.style.display = panel.getAttribute('data-settings-panel') === target
                            ? 'block'
                            : 'none';
                    });
                });
            });

            const avatarInput = document.getElementById('settings-avatar');
            const avatarPreview = document.getElementById('settings-avatar-preview');
            if (avatarInput && avatarPreview) {
                avatarInput.addEventListener('change', () => {
                    const file = avatarInput.files && avatarInput.files[0];
                    if (!file) {
                        return;
                    }

                    const reader = new FileReader();
                    reader.onload = (event) => {
                        if (typeof event.target?.result !== 'string') {
                            return;
                        }
                        avatarPreview.innerHTML = '';
                        const img = document.createElement('img');
                        img.src = event.target.result;
                        img.alt = 'Pratinjau foto profil';
                        avatarPreview.appendChild(img);
                    };
                    reader.readAsDataURL(file);
                });
            }
        })();
    </script>
@endpush
