@extends('layout.app')

@section('title', 'Batas Permintaan Tercapai (429) — Reflektif')

@php
    $headers = isset($exception) && method_exists($exception, 'getHeaders') ? $exception->getHeaders() : [];
    $retryAfterSeconds = isset($headers['Retry-After']) && is_numeric($headers['Retry-After'])
        ? (int) $headers['Retry-After']
        : null;
    $waitLabel = null;
    if ($retryAfterSeconds !== null && $retryAfterSeconds > 0) {
        if ($retryAfterSeconds >= 3600) {
            $hours = (int) ceil($retryAfterSeconds / 3600);
            $waitLabel = "sekitar {$hours} jam";
        } elseif ($retryAfterSeconds >= 60) {
            $minutes = (int) ceil($retryAfterSeconds / 60);
            $waitLabel = "sekitar {$minutes} menit";
        } else {
            $waitLabel = "{$retryAfterSeconds} detik";
        }
    }

    $previousUrl = url()->previous();
    $backUrl = $previousUrl && $previousUrl !== url()->current() ? $previousUrl : route('home');
@endphp

@section('content')
    <main class="rf-container min-vh-100 d-flex align-items-center justify-content-center py-5">
        <section class="rf-card p-4 p-md-5 text-center" style="max-width: 560px;" aria-labelledby="error-429-title">
            <span class="rf-badge-neutral mb-3">HTTP 429 &middot; Batas Kuota Sementara</span>
            <h1 id="error-429-title" class="h3 fw-bold mb-3">Batas Permintaan Tercapai</h1>

            <p class="rf-text-muted small lh-base mb-3">
                Anda telah mencapai batas jumlah permintaan yang diizinkan sementara waktu
                (termasuk batas harian <strong>AI Socratic Partner</strong> maksimal 10x/hari
                atau <strong>AI Recall Recap</strong> 5x/hari — sistem turut menghitung percobaan yang gagal sebelumnya).
            </p>

            @if ($waitLabel !== null)
                <p class="small fw-semibold rf-text-olive mb-4">
                    Silakan coba kembali dalam {{ $waitLabel }}.
                </p>
            @endif

            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="{{ $backUrl }}" class="rf-btn-primary">Kembali ke Halaman Sebelumnya</a>
                @auth
                    @if (auth()->user()->hasRole('member'))
                        <a href="{{ route('dashboard') }}" class="rf-btn-secondary">Ke Beranda Member</a>
                    @endif
                @else
                    <a href="{{ route('home') }}" class="rf-btn-secondary">Ke Beranda</a>
                @endauth
            </div>
        </section>
    </main>
@endsection
