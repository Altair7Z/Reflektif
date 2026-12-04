@extends('layout.app')

@section('title', 'Beranda — Reflektif')

@php
    $nowWib = now('Asia/Jakarta')->locale('id');
    $hour = $nowWib->hour;
    $greeting = match (true) {
        $hour >= 4 && $hour < 11 => 'Selamat Pagi',
        $hour >= 11 && $hour < 15 => 'Selamat Siang',
        $hour >= 15 && $hour < 18 => 'Selamat Sore',
        default => 'Selamat Malam',
    };
    $firstRecall = $recallEligibleJournals->first();
@endphp

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="rf-alert-danger small mb-4" role="alert">{{ session('error') }}</div>
        @endif

        @if ($errors->has('google'))
            <div class="rf-alert-danger small mb-4" role="alert">{{ $errors->first('google') }}</div>
        @endif

        <div class="row g-5">
            {{-- Kolom Utama Kiri --}}
            <div class="col-12 col-lg-8 min-w-0">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 border-bottom rf-border-divider pb-4 mb-4">
                    <div>
                        <h1 class="h2 fw-bold mb-1">{{ $greeting }}, {{ auth()->user()->name }}.</h1>
                        <p class="rf-text-muted small mb-0">
                            {{ $nowWib->translatedFormat('l, d F Y · H.i') }} WIB. Mari mulai hari dengan refleksi yang jernih.
                        </p>
                    </div>
                    <a href="{{ route('journals.create') }}" class="rf-btn-primary flex-shrink-0">
                        Tulis Jurnal Baru
                    </a>
                </div>

                {{-- Ringkasan Statistik Ringan --}}
                <div class="row g-3 mb-4">
                    <div class="col-4">
                        <div class="rf-card p-3">
                            <div class="rf-text-subtle small">Total Jurnal</div>
                            <div class="h4 fw-bold mb-0 mt-1">{{ $stats['total_journals'] }}</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="rf-card p-3">
                            <div class="rf-text-subtle small">Bulan Ini</div>
                            <div class="h4 fw-bold mb-0 mt-1">{{ $stats['journals_this_month'] }}</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="rf-card p-3">
                            <div class="rf-text-subtle small">Tujuan Aktif</div>
                            <div class="h4 fw-bold rf-text-olive mb-0 mt-1">{{ $stats['active_goals'] }}</div>
                        </div>
                    </div>
                </div>

                {{-- Jurnal Terbaru --}}
                <section aria-labelledby="recent-member-journals-title">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 id="recent-member-journals-title" class="h5 fw-bold mb-0">Jurnal Terbaru</h2>
                        <a href="{{ route('journals.index') }}" class="small fw-semibold rf-text-olive text-decoration-none">
                            Lihat Semua Catatan
                        </a>
                    </div>

                    <div class="row g-4">
                        @forelse ($recentJournals as $journal)
                            <div class="col-12 col-md-6">
                                <article class="rf-card rf-card-hover p-4 h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                            <time class="rf-text-subtle small" datetime="{{ $journal->created_at?->toDateString() }}">
                                                {{ $journal->created_at?->translatedFormat('d M Y') }}
                                            </time>
                                            <span class="rf-badge-neutral">
                                                {{ $journal->status === 'draft' ? 'Draft' : ($journal->status === 'archived' ? 'Arsip' : ucfirst($journal->visibility)) }}
                                            </span>
                                        </div>

                                        <h3 class="h5 fw-bold lh-sm mb-2 rf-wrap-anywhere">
                                            <a href="{{ route('journals.show', $journal) }}" class="text-decoration-none text-dark">
                                                {{ $journal->title }}
                                            </a>
                                        </h3>

                                        <p class="rf-text-muted small lh-base mb-0 rf-wrap-anywhere">
                                            {{ \App\Support\JournalContent::excerpt($journal->content_encrypted, 130) }}
                                        </p>
                                    </div>

                                    @if ($journal->tags->isNotEmpty())
                                        <div class="d-flex flex-wrap gap-2 mt-3">
                                            @foreach ($journal->tags as $tag)
                                                <span class="rf-tag">#{{ $tag->name }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                </article>
                            </div>
                        @empty
                            <div class="col-12">
                                <div class="rf-card p-4 text-center rf-text-muted small">
                                    Kamu belum menulis jurnal. Mulai tulis refleksi pertamamu hari ini.
                                </div>
                            </div>
                        @endforelse
                    </div>
                </section>

                <div class="mt-4 d-flex flex-wrap gap-3">
                    <a href="{{ route('goals.index') }}" class="rf-btn-secondary">
                        Tujuan Pertumbuhan
                    </a>
                    <a href="{{ route('journals.recall.index') }}" class="rf-btn-outline-olive">
                        Journal Recall
                    </a>
                </div>
            </div>

            {{-- Kolom Sidebar Kanan --}}
            <aside class="col-12 col-lg-4">
                <div class="border-start-lg ps-lg-4 d-flex flex-column gap-4">
                    {{-- Agenda Manual + Sinkron Google Calendar --}}
                    <x-agenda-sidebar :dailyAgendas="$dailyAgendas ?? collect()"
                        :weeklyAgendas="$weeklyAgendas ?? collect()"
                        :hasGoogleConnection="$hasGoogleConnection ?? false"
                        heading="Agenda Hari Ini" />

                    {{-- Energy Minggu Ini --}}
                    <section>
                        <h2 class="h6 fw-bold mb-2">Energy Minggu Ini</h2>
                        <div class="rf-card p-3 mb-2">
                            <div class="d-flex justify-content-between text-center">
                                @foreach ($weeklyDays as $day)
                                    <div class="d-flex flex-column align-items-center gap-1">
                                        <span class="rounded-circle d-inline-block"
                                            style="width: 10px; height: 10px; background-color: {{ $day['is_today'] ? 'var(--rf-olive)' : ($day['has_entry'] ? 'var(--rf-btn-primary)' : '#DFDDD0') }};"></span>
                                        <span class="rf-text-muted" style="font-size: 0.72rem; font-weight: {{ $day['is_today'] ? '700' : '500' }};">
                                            {{ $day['label'] }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <p class="rf-text-muted small mb-0">
                            @if ($weeklyEnergyAvg !== null)
                                Energi mingguan rata-rata {{ $weeklyEnergyAvg > 0 ? '+' . $weeklyEnergyAvg : $weeklyEnergyAvg }}. Pertahankan konsistensi refleksi.
                            @else
                                Belum ada catatan skor energi pada minggu ini.
                            @endif
                        </p>
                    </section>

                    {{-- Widget Journal Recall --}}
                    @if ($recallNotificationsEnabled && $firstRecall)
                        <section class="rf-card p-4" aria-labelledby="recall-widget-title">
                            <div class="rf-text-subtle small mb-1" id="recall-widget-title">Journal Recall</div>
                            <h3 class="h6 fw-bold mb-1">{{ $firstRecall->title }}</h3>
                            <p class="rf-text-subtle small mb-2">
                                Terakhir dibuka {{ $firstRecall->last_owner_opened_at?->translatedFormat('d M Y') ?? '-' }}
                                @if ($firstRecall->last_owner_opened_at)
                                    &middot; {{ (int) $firstRecall->last_owner_opened_at->diffInDays(now()) }} hari
                                @endif
                            </p>
                            <p class="rf-text-muted small lh-base mb-3">
                                {{ \App\Support\JournalContent::excerpt($firstRecall->content_encrypted, 100) }}
                            </p>
                            <div class="d-flex flex-column gap-2">
                                <a href="{{ route('journals.show', $firstRecall) }}" class="rf-btn-primary w-100">
                                    Buka jurnal
                                </a>
                                <a href="{{ route('journals.recall.index') }}" class="rf-btn-outline-olive w-100">
                                    Lihat semua ({{ $recallEligibleJournals->count() }})
                                </a>
                                <form action="{{ route('settings.recall.update') }}" method="POST" class="m-0">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="journal_recall_notifications_enabled" value="0">
                                    <button type="submit" class="rf-btn-secondary w-100">
                                        Sembunyikan pengingat
                                    </button>
                                </form>
                            </div>
                        </section>
                    @endif
                </div>
            </aside>
        </div>
    </main>

    <x-agenda-create-modal :dailyAgendas="$dailyAgendas ?? collect()"
        :weeklyAgendas="$weeklyAgendas ?? collect()"
        :hasGoogleConnection="$hasGoogleConnection ?? false" />
@endsection
