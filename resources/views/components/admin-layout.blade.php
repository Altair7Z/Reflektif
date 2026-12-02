@props([
    'title' => 'Administrasi — Reflektif',
    'activeMenu' => 'dashboard',
])

@php
    $authUser = auth()->user();
    $isAdmin = $authUser?->hasRole('admin') ?? false;
    $isMember = $authUser?->hasRole('member') ?? false;
@endphp

@extends('layout.app')

@section('title', $title)

@section('content')
    <header class="rf-navbar">
        <div class="rf-container d-flex flex-wrap align-items-center justify-content-between gap-3 py-3">
            <a class="text-decoration-none fw-bold fs-5 text-dark"
                href="{{ $isAdmin ? route('admin.dashboard') : route('moderation.reports.index') }}">
                Reflektif / {{ $isAdmin ? 'Administrasi' : 'Moderasi' }}
            </a>

            <span class="small fw-semibold rf-text-muted d-none d-md-inline">
                {{ $isAdmin ? 'Area Admin' : 'Area Moderator' }} &middot; {{ $authUser?->name }}
            </span>

            <div class="d-flex align-items-center gap-3">
                <a class="small text-decoration-none text-dark"
                    href="{{ $isMember ? route('dashboard') : route('home') }}">
                    Kembali ke Reflektif
                </a>
                <form action="{{ route('logout') }}" method="POST" class="d-inline m-0">
                    @csrf
                    <button type="submit" class="rf-btn-secondary py-1 px-3 small">Keluar</button>
                </form>
            </div>
        </div>
    </header>

    <div class="rf-container">
        <div class="row g-0" style="min-height: calc(100vh - 80px);">
            <aside class="col-12 col-md-3 col-lg-2 border-bottom border-md-top-0 border-end-md rf-border-divider py-4 pe-md-4">
                <p class="rf-label text-uppercase mb-3">{{ $isAdmin ? 'ADMINISTRASI' : 'MODERASI' }}</p>

                <nav class="d-flex flex-md-column gap-1 overflow-x-auto" aria-label="Navigasi panel">
                    @if ($isAdmin)
                        <a href="{{ route('admin.dashboard') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'dashboard' ? 'active' : '' }}">
                            Ringkasan
                        </a>
                        <a href="{{ route('admin.users.index') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'users' ? 'active' : '' }}">
                            Pengguna
                        </a>
                        <a href="{{ route('moderation.reports.index') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'reports' ? 'active' : '' }}">
                            Laporan
                        </a>
                        <a href="{{ route('moderation.actions.index') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'audit' ? 'active' : '' }}">
                            Audit Moderasi
                        </a>
                        <a href="{{ route('admin.prompts.index') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'prompts' ? 'active' : '' }}">
                            Reflection Prompts
                        </a>
                        <a href="{{ route('admin.tags.index') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'tags' ? 'active' : '' }}">
                            Tags
                        </a>
                    @else
                        <a href="{{ route('moderation.reports.index') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'reports' ? 'active' : '' }}">
                            Workspace Antrean
                        </a>
                        <a href="{{ route('moderation.actions.index') }}"
                            class="rf-sidebar-link {{ $activeMenu === 'audit' ? 'active' : '' }}">
                            Riwayat Tindakan
                        </a>
                    @endif
                </nav>

                <p class="rf-text-muted small mt-4 mb-0 lh-base d-none d-md-block" style="font-size: 0.78rem;">
                    Konten privat tidak tersedia di area administrasi.
                </p>
            </aside>

            <main class="col-12 col-md-9 col-lg-10 py-4 py-md-5 ps-md-5">
                {{ $slot }}
            </main>
        </div>
    </div>
@endsection
