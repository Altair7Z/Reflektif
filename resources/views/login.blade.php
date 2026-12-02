@extends('layout.app')

@section('title', 'Masuk — Reflektif')

@section('content')
    <main class="d-flex min-vh-100 align-items-center justify-content-center px-3 py-5">
        <section class="rf-card w-100 p-4 p-sm-5" style="max-width: 480px; box-shadow: 0 8px 24px rgba(131,143,0,0.03);"
            aria-labelledby="login-title">
            <header class="text-center mb-4">
                <a class="d-inline-flex flex-column align-items-center text-decoration-none rf-text-olive mb-3"
                    href="{{ route('home') }}" aria-label="Reflektif, halaman utama">
                    <span class="fs-2 fw-bold">Reflektif</span>
                    <span style="width: 24px; height: 2px; background-color: var(--rf-olive); border-radius: 99px;"
                        aria-hidden="true"></span>
                </a>
                <h1 id="login-title" class="h4 fw-bold mb-0">Masuk ke Akun Anda</h1>
            </header>

            @if (session('success'))
                <div class="rf-alert-success small mb-3" role="status" aria-live="polite">{{ session('success') }}</div>
            @endif

            @if (session('status'))
                <div class="rf-alert-success small mb-3" role="status" aria-live="polite">{{ session('status') }}</div>
            @endif

            <form action="{{ route('login.store') }}" method="POST">
                @csrf

                @if ($errors->has('email') && ! old('email'))
                    <div class="rf-alert-danger small mb-3" role="alert">{{ $errors->first('email') }}</div>
                @endif

                <div class="mb-3">
                    <label class="rf-label text-uppercase" for="email">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email"
                        inputmode="email" required
                        class="form-control rf-input @error('email') is-invalid @enderror">
                    @error('email')
                        <div class="text-danger small mt-1" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="rf-label text-uppercase" for="password">Password</label>
                    <div class="input-group">
                        <input id="password" name="password" type="password" autocomplete="current-password" required
                            class="form-control rf-input border-end-0">
                        <button type="button" class="btn bg-white border rf-border-divider rf-text-muted"
                            aria-label="Tampilkan password" aria-controls="password" aria-pressed="false"
                            data-password-toggle>
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                    @error('password')
                        <div class="text-danger small mt-1" role="alert">{{ $message }}</div>
                    @enderror
                    <div class="text-end mt-2">
                        @if (\Illuminate\Support\Facades\Route::has('password.request'))
                            <a class="small fw-medium rf-text-olive text-decoration-none"
                                href="{{ route('password.request') }}">Lupa Password?</a>
                        @else
                            <span class="small rf-text-muted" aria-disabled="true"
                                title="Pemulihan password belum tersedia">Lupa Password?</span>
                        @endif
                    </div>
                </div>

                <button type="submit" class="rf-btn-primary w-100 py-2.5 mt-2">Masuk</button>
            </form>

            <div class="d-flex align-items-center gap-3 my-4 rf-text-subtle small" role="separator" aria-label="atau">
                <hr class="flex-grow-1 m-0 rf-border-divider opacity-100">
                <span>atau</span>
                <hr class="flex-grow-1 m-0 rf-border-divider opacity-100">
            </div>

            <p class="text-center rf-text-muted small mb-0">
                Belum punya akun?
                <a class="fw-semibold rf-text-olive text-decoration-none" href="{{ route('register') }}">Daftar</a>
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
