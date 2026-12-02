@extends('layout.app')

@section('title', 'Tujuan Pertumbuhan — Reflektif')

@php
    $counts = $statusCounts ?? ['all' => $goals->total(), 'active' => 0, 'completed' => 0, 'archived' => 0];
@endphp

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <p class="small rf-text-subtle mb-2">
            <a href="{{ route('journals.index') }}" class="rf-text-muted text-decoration-none">Catatan</a>
            /
            <span class="fw-semibold rf-text-olive">Tujuan Pertumbuhan</span>
        </p>

        <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="h2 fw-bold mb-1">Tujuan Pertumbuhan</h1>
                <p class="rf-text-muted small mb-0">Ruang untuk melihat arah tumbuhmu, tanpa terburu-buru.</p>
            </div>
            <a href="{{ route('goals.create') }}" class="rf-btn-primary">Buat Tujuan</a>
        </header>

        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
        @endif

        {{-- Filter Status Buttons --}}
        <div class="d-flex flex-wrap gap-2 mb-4" role="navigation" aria-label="Filter status tujuan">
            <a href="{{ route('goals.index') }}"
                class="{{ $activeStatus === '' ? 'rf-btn-primary' : 'rf-btn-secondary' }}">
                Semua ({{ $counts['all'] }})
            </a>
            <a href="{{ route('goals.index', ['status' => 'active']) }}"
                class="{{ $activeStatus === 'active' ? 'rf-btn-primary' : 'rf-btn-secondary' }}">
                Aktif ({{ $counts['active'] }})
            </a>
            <a href="{{ route('goals.index', ['status' => 'completed']) }}"
                class="{{ $activeStatus === 'completed' ? 'rf-btn-primary' : 'rf-btn-secondary' }}">
                Selesai ({{ $counts['completed'] }})
            </a>
            <a href="{{ route('goals.index', ['status' => 'archived']) }}"
                class="{{ $activeStatus === 'archived' ? 'rf-btn-primary' : 'rf-btn-secondary' }}">
                Diarsipkan ({{ $counts['archived'] }})
            </a>
        </div>

        {{-- Daftar Tujuan --}}
        <section class="d-flex flex-column gap-3" aria-label="Daftar tujuan pertumbuhan">
            @forelse ($goals as $goal)
                <article class="rf-card rf-card-hover p-4">
                    <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="small rf-text-muted mb-1">
                                <span class="fw-semibold">
                                    {{ $goal->status === 'active' ? 'Aktif' : ($goal->status === 'completed' ? 'Selesai' : 'Diarsipkan') }}
                                </span>
                                &middot;
                                {{ $goal->journal_entries_count }} jurnal
                            </div>
                            <h2 class="h5 fw-bold mb-1">
                                <a href="{{ route('goals.show', $goal) }}" class="text-decoration-none text-dark">
                                    {{ $goal->title }}
                                </a>
                            </h2>
                            @if ($goal->description)
                                <p class="rf-text-muted small mb-2">{{ \Illuminate\Support\Str::limit($goal->description, 160) }}</p>
                            @endif
                            <p class="rf-text-subtle small mb-0">
                                Target: {{ $goal->target_date ? $goal->target_date->translatedFormat('d M Y') : 'Tanpa target tanggal' }}
                            </p>
                        </div>

                        <div class="flex-shrink-0">
                            <a href="{{ route('goals.show', $goal) }}" class="rf-btn-secondary">Lihat Tujuan</a>
                        </div>
                    </div>
                </article>
            @empty
                <div class="rf-card p-4">
                    <h2 class="h6 fw-bold mb-1">Belum ada tujuan pertumbuhan</h2>
                    <p class="rf-text-muted small mb-0">
                        Mulai dari satu hal yang ingin kamu pahami. Kamu tetap bisa menulis jurnal tanpa membuat tujuan.
                    </p>
                </div>
            @endforelse
        </section>

        @if ($goals->hasPages())
            <div class="mt-4 pt-3 border-top rf-border-divider">
                {{ $goals->links() }}
            </div>
        @endif
    </main>
@endsection
