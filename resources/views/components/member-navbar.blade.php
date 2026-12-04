@php
    $member = auth()->user();
    $isMember = $member?->hasRole('member') ?? false;
    $isAdmin = $member?->hasRole('admin') ?? false;
    $isModerator = $member?->hasRole('moderator') ?? false;
    $homeRoute = $isMember ? route('dashboard') : ($isAdmin ? route('admin.dashboard') : ($isModerator ? route('moderation.reports.index') : route('home')));
@endphp

<header class="rf-navbar">
    <nav class="rf-container d-flex flex-wrap align-items-center justify-content-between gap-3 py-3"
        aria-label="Navigasi utama">
        <div class="d-flex flex-wrap align-items-center gap-4 gap-md-5">
            <a class="rf-brand" href="{{ $homeRoute }}">Reflektif</a>

            <div class="d-flex flex-wrap align-items-center gap-4">
                @if ($isMember)
                    <a href="{{ route('dashboard') }}"
                        class="rf-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                        @if (request()->routeIs('dashboard')) aria-current="page" @endif>
                        Beranda
                    </a>
                    <a href="{{ route('journals.index') }}"
                        class="rf-nav-link {{ request()->routeIs('journals.*') ? 'active' : '' }}"
                        @if (request()->routeIs('journals.*')) aria-current="page" @endif>
                        Catatan
                    </a>
                    <a href="{{ route('public-garden') }}"
                        class="rf-nav-link {{ request()->routeIs('public-garden*', 'profil-penulis-guest') ? 'active' : '' }}"
                        @if (request()->routeIs('public-garden*', 'profil-penulis-guest')) aria-current="page" @endif>
                        Public Garden
                    </a>
                    <a href="{{ route('goals.index') }}"
                        class="rf-nav-link {{ request()->routeIs('goals.*') ? 'active' : '' }}"
                        @if (request()->routeIs('goals.*')) aria-current="page" @endif>
                        Tujuan
                    </a>
                @else
                    <a href="{{ route('home') }}" class="rf-nav-link">Beranda</a>
                    <a href="{{ route('public-garden') }}" class="rf-nav-link">Public Garden</a>
                @endif

                @if ($isAdmin)
                    <a href="{{ route('admin.dashboard') }}" class="rf-badge-olive text-decoration-none">
                        Panel Admin
                    </a>
                @elseif ($isModerator)
                    <a href="{{ route('moderation.reports.index') }}" class="rf-badge-olive text-decoration-none">
                        Workspace Moderasi
                    </a>
                @endif
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            @if ($member)
                @php
                    $isViewingOwnProfile = request()->routeIs('profil-penulis-guest')
                        && request()->route('username') === $member->username;
                @endphp
                @if (filled($member->username))
                    <a href="{{ route('profil-penulis-guest', ['username' => $member->username]) }}"
                        class="d-flex align-items-center gap-2 text-decoration-none rf-navbar-profile {{ $isViewingOwnProfile ? 'active' : '' }}"
                        @if ($isViewingOwnProfile) aria-current="page" @endif
                        title="Lihat profil {{ $member->name }}">
                        <x-user-avatar :user="$member" :size="32" font-size="0.75rem" :decorative="true" />
                        <span class="d-none d-sm-inline small fw-semibold text-truncate" style="max-width: 150px;">
                            {{ $member->name }}
                        </span>
                    </a>
                @else
                    <div class="d-flex align-items-center gap-2">
                        <x-user-avatar :user="$member" :size="32" font-size="0.75rem" :decorative="true" />
                        <span class="d-none d-sm-inline small fw-semibold text-truncate" style="max-width: 150px;">
                            {{ $member->name }}
                        </span>
                    </div>
                @endif

                @if ($isMember)
                    <span class="vr" style="height: 20px; background-color: var(--rf-border); opacity: 1;"
                        aria-hidden="true"></span>
                    <a href="{{ route('settings.recall.edit') }}"
                        class="btn btn-sm d-inline-flex align-items-center justify-content-center {{ request()->routeIs('settings.*') ? 'border-dark bg-white' : 'border-0' }}"
                        style="width: 34px; height: 34px; border-radius: 8px; color: var(--rf-text);"
                        aria-label="Pengaturan akun" title="Pengaturan akun">
                        <i class="fa-solid fa-gear"></i>
                    </a>
                @endif

                <form action="{{ route('logout') }}" method="POST" class="d-inline m-0">
                    @csrf
                    <button type="submit" class="rf-btn-secondary py-1 px-3 small">
                        Keluar
                    </button>
                </form>
            @endif
        </div>
    </nav>
</header>
