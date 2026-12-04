@extends('layout.app')

@section('title', 'Riwayat AI — ' . $journalEntry->title . ' — Reflektif')

@section('content')
    <x-member-navbar />

    <main class="rf-container py-5">
        <nav class="small rf-text-subtle d-flex flex-wrap align-items-center gap-2 mb-3" aria-label="Breadcrumb">
            <a href="{{ route('journals.index') }}" class="rf-text-muted text-decoration-none">Catatan</a>
            <span>/</span>
            <a href="{{ route('journals.show', $journalEntry) }}" class="rf-text-muted text-decoration-none">
                {{ \Illuminate\Support\Str::limit($journalEntry->title, 40) }}
            </a>
            <span>/</span>
            <span class="fw-semibold rf-text-olive" aria-current="page">Riwayat AI</span>
        </nav>

        <header class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="h2 fw-bold mb-1">Riwayat AI Reflektif</h1>
                <p class="rf-text-muted small mb-0">
                    Catatan interaksi Socratic Partner dan ringkasan Journal Recall untuk
                    <strong>{{ $journalEntry->title }}</strong>
                </p>
            </div>
            <a href="{{ route('journals.show', $journalEntry) }}" class="rf-btn-secondary">
                Kembali ke Jurnal
            </a>
        </header>

        @if (session('success'))
            <div class="rf-alert-success small mb-4" role="status">{{ session('success') }}</div>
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

        <div class="row g-4">
            {{-- Daftar Riwayat Interaksi --}}
            <div class="col-12 col-lg-8 min-w-0">
                <div class="d-flex flex-column gap-3 min-w-0">
                    @forelse ($interactions as $interaction)
                        <x-ai-interaction-dropdown :interaction="$interaction" :open="$loop->first" variant="full" />
                    @empty
                        <div class="rf-card p-5 text-center rf-text-muted small">
                            Belum ada interaksi AI untuk jurnal ini.
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Form Pertanyaan Socratic Baru --}}
            <aside class="col-12 col-lg-4">
                <div class="rf-card p-4 mb-3">
                    <h2 class="h6 fw-bold mb-2">Privasi &amp; Persetujuan AI</h2>
                    <p class="rf-text-muted small mb-0">
                        Riwayat ini tersimpan terenkripsi dan hanya dapat diakses oleh pemilik jurnal. Layanan AI hanya
                        dipanggil ketika kamu mengajukan permintaan dengan persetujuan eksplisit.
                    </p>
                </div>

                @if ($journalEntry->status !== 'archived')
                    <form class="rf-card p-4" action="{{ route('journals.ai-interactions.store', $journalEntry) }}"
                        method="POST">
                        @csrf
                        <h2 class="h6 fw-bold mb-3">Tanya AI Socratic Partner</h2>
                        <div class="mb-3">
                            <label for="riwayat-ai-question" class="rf-label">Pertanyaan Refleksi</label>
                            <textarea id="riwayat-ai-question" name="question" rows="4" maxlength="2000" required
                                placeholder="Tuliskan pertanyaan atau sudut pandang yang ingin digali..."
                                class="form-control rf-input">{{ old('question') }}</textarea>
                        </div>
                        <label class="d-flex align-items-start gap-2 small rf-text-muted mb-3" style="cursor: pointer;">
                            <input type="checkbox" name="consent" value="1" required @checked(old('consent'))
                                class="form-check-input mt-1">
                            <span>Saya setuju isi jurnal dikirim ke AI untuk permintaan refleksi ini.</span>
                        </label>
                        <button type="submit" class="rf-btn-primary w-100">Kirim Pertanyaan</button>
                    </form>
                @else
                    <div class="rf-card p-4 small rf-text-muted">
                        Jurnal yang diarsipkan bersifat baca-saja dan tidak dapat memulai sesi AI baru.
                    </div>
                @endif
            </aside>
        </div>
    </main>
@endsection
