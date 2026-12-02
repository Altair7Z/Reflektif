@extends('layout.app')

@section('title', 'Daftar — Reflektif')

@section('content')
    <main class="d-flex min-vh-100 align-items-center justify-content-center px-3 py-5">
        <section class="rf-card w-100 p-4 p-sm-5" style="max-width: 480px; box-shadow: 0 8px 24px rgba(131,143,0,0.03);"
            aria-labelledby="register-title">
            <header class="text-center mb-4">
                <a class="d-inline-flex flex-column align-items-center text-decoration-none rf-text-olive mb-3"
                    href="{{ route('home') }}" aria-label="Reflektif, halaman utama">
                    <span class="fs-2 fw-bold">Reflektif</span>
                    <span style="width: 24px; height: 2px; background-color: var(--rf-olive); border-radius: 99px;"
                        aria-hidden="true"></span>
                </a>
                <h1 class="h4 fw-bold mb-0" id="register-title">Buat Akun Baru</h1>
            </header>

            @if ($errors->any())
                <div class="rf-alert-danger small mb-3" role="alert" aria-live="assertive">
                    <p class="fw-semibold mb-1">Periksa kembali data yang Anda masukkan.</p>
                    <ul class="mb-0 ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('register.store') }}" method="POST">
                @csrf

                <div class="mb-3">
                    <label class="rf-label text-uppercase" for="name">Nama lengkap</label>
                    <input id="name" name="name" type="text" placeholder="Nama lengkap" autocomplete="name"
                        value="{{ old('name') }}" required class="form-control rf-input">
                    @error('name')
                        <div class="text-danger small mt-1" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="rf-label text-uppercase" for="username">Username</label>
                    <input id="username" name="username" type="text" placeholder="Pilih username"
                        autocomplete="username" autocapitalize="none" spellcheck="false" value="{{ old('username') }}"
                        required class="form-control rf-input">
                    @error('username')
                        <div class="text-danger small mt-1" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="rf-label text-uppercase" for="email">Email</label>
                    <input id="email" name="email" type="email" placeholder="nama@email.com" autocomplete="email"
                        inputmode="email" autocapitalize="none" spellcheck="false" value="{{ old('email') }}" required
                        class="form-control rf-input">
                    @error('email')
                        <div class="text-danger small mt-1" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="rf-label text-uppercase" for="password">Password</label>
                    <div class="input-group">
                        <input id="password" name="password" type="password" placeholder="Buat password"
                            autocomplete="new-password" required class="form-control rf-input border-end-0">
                        <button type="button" class="btn bg-white border rf-border-divider rf-text-muted"
                            aria-label="Tampilkan password" aria-controls="password" aria-pressed="false"
                            data-password-toggle>
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                    @error('password')
                        <div class="text-danger small mt-1" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="rf-label text-uppercase" for="password-confirmation">Konfirmasi password</label>
                    <div class="input-group">
                        <input id="password-confirmation" name="password_confirmation" type="password"
                            placeholder="Ulangi password" autocomplete="new-password" required
                            class="form-control rf-input border-end-0">
                        <button type="button" class="btn bg-white border rf-border-divider rf-text-muted"
                            aria-label="Tampilkan konfirmasi password" aria-controls="password-confirmation"
                            aria-pressed="false" data-password-toggle>
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="rf-btn-primary w-100 py-2.5 mt-2">Daftar</button>
            </form>

            <div class="d-flex align-items-center gap-3 my-4 rf-text-subtle small" role="separator" aria-label="atau">
                <hr class="flex-grow-1 m-0 rf-border-divider opacity-100">
                <span>atau</span>
                <hr class="flex-grow-1 m-0 rf-border-divider opacity-100">
            </div>

            <p class="text-center rf-text-muted small mb-0">
                Sudah punya akun?
                <a class="fw-semibold rf-text-olive text-decoration-none" href="{{ route('login') }}">Masuk</a>
            </p>
        </section>
    </main>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
            toggle.addEventListener('click', () => {
                const input = document.getElementById(toggle.getAttribute('aria-controls'));
                const reveal = input.type === 'password';
                input.type = reveal ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', String(reveal));
                toggle.setAttribute('aria-label', reveal ? 'Sembunyikan password' : 'Tampilkan password');
            });
        });
    </script>
@endpush
