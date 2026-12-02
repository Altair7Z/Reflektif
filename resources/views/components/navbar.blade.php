<header class="rf-navbar">
    <nav class="rf-container navbar navbar-expand-md py-3" aria-label="Navigasi utama">
        <div class="d-flex align-items-center gap-4 gap-md-5 flex-wrap w-100 justify-content-between">
            <div class="d-flex align-items-center gap-4 gap-md-5 flex-wrap">
                <a class="rf-brand" href="{{ route('home') }}">Reflektif</a>

                <div class="d-flex align-items-center gap-4">
                    <a href="{{ route('home') }}"
                        class="rf-nav-link {{ request()->routeIs('home') ? 'active' : '' }}"
                        @if (request()->routeIs('home')) aria-current="page" @endif>
                        Beranda
                    </a>
                    <a href="{{ route('public-garden') }}"
                        class="rf-nav-link {{ request()->routeIs('public-garden*', 'profil-penulis-guest') ? 'active' : '' }}"
                        @if (request()->routeIs('public-garden*', 'profil-penulis-guest')) aria-current="page" @endif>
                        Public Garden
                    </a>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3">
                <a href="{{ route('login') }}" class="text-decoration-none fw-semibold rf-text-olive small">
                    Masuk
                </a>
                <a href="{{ route('register') }}" class="rf-btn-primary">
                    Daftar
                </a>
            </div>
        </div>
    </nav>
</header>
