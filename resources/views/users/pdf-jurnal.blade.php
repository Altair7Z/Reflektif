<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>{{ $journalEntry->title }} — Reflektif</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #2D2D2D;
            font-size: 11pt;
            line-height: 1.6;
            margin: 24px 28px;
        }

        .brand-bar {
            border-bottom: 2px solid #838F00;
            padding-bottom: 10px;
            margin-bottom: 18px;
        }

        .brand-title {
            font-size: 14pt;
            font-weight: bold;
            color: #667000;
            margin: 0;
        }

        .brand-subtitle {
            font-size: 8.5pt;
            color: #666459;
            margin: 2px 0 0;
        }

        .meta-line {
            font-size: 9pt;
            color: #666459;
            margin-bottom: 10px;
        }

        .badge {
            display: inline-block;
            background-color: #ECEAD9;
            border: 1px solid #D8D3BE;
            border-radius: 4px;
            padding: 2px 7px;
            font-size: 8.5pt;
            color: #2D2D2D;
            margin-right: 4px;
        }

        .badge-olive {
            background-color: #DADEAC;
            border-color: #BEC570;
        }

        h1.doc-title {
            font-size: 18pt;
            font-weight: bold;
            color: #1F1F1F;
            margin: 10px 0 8px;
            line-height: 1.3;
        }

        .tags-row {
            margin: 8px 0 14px;
        }

        .tag-pill {
            display: inline-block;
            background-color: #F2F4DC;
            border: 1px solid #DADEAC;
            border-radius: 4px;
            padding: 2px 6px;
            font-size: 8.5pt;
            color: #4A5200;
            margin-right: 4px;
        }

        .box {
            background-color: #FAF9F3;
            border: 1px solid #E8E4D5;
            border-left: 3px solid #838F00;
            border-radius: 6px;
            padding: 10px 12px;
            margin-bottom: 16px;
        }

        .box-label {
            font-size: 8.5pt;
            font-weight: bold;
            color: #667000;
            margin-bottom: 4px;
            text-transform: uppercase;
        }

        .journal-body {
            font-size: 10.5pt;
            line-height: 1.7;
            margin-bottom: 20px;
            word-wrap: break-word;
        }

        .journal-body h1 {
            font-size: 15pt;
            margin: 14px 0 6px;
        }

        .journal-body h2 {
            font-size: 13pt;
            margin: 12px 0 5px;
        }

        .journal-body h3 {
            font-size: 11.5pt;
            margin: 10px 0 4px;
        }

        .journal-body p {
            margin: 0 0 8px;
        }

        .journal-body ul,
        .journal-body ol {
            padding-left: 20px;
            margin: 0 0 8px;
        }

        .journal-body blockquote {
            border-left: 3px solid #838F00;
            background-color: #FAF9F3;
            padding: 6px 10px;
            margin: 8px 0;
            color: #666459;
        }

        .section-heading {
            font-size: 11.5pt;
            font-weight: bold;
            border-top: 1px solid #E8E4D5;
            padding-top: 12px;
            margin: 16px 0 8px;
        }

        .followup-item {
            background-color: #FCFAF4;
            border: 1px solid #E8E4D5;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 8px;
        }

        .followup-meta {
            font-size: 8.5pt;
            color: #666459;
            margin-bottom: 4px;
        }
    </style>
</head>

<body>
    <header class="brand-bar">
        <p class="brand-title">Reflektif</p>
        <p class="brand-subtitle">
            Ekspor Catatan Jurnal &middot; Dicetak {{ now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H.i') }} WIB
        </p>
    </header>

    <div class="meta-line">
        @php
            $statusLabel = $journalEntry->status === 'draft'
                ? 'Draft'
                : ($journalEntry->status === 'archived' ? 'Diarsipkan' : 'Terbit');
            $visibilityLabel = match ($journalEntry->visibility) {
                'public' => 'Publik',
                'community' => 'Komunitas',
                default => 'Pribadi',
            };
            $entryDate = ($journalEntry->published_at ?? $journalEntry->created_at)?->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y');
        @endphp
        <span class="badge badge-olive">{{ $statusLabel }}</span>
        <span class="badge">{{ $visibilityLabel }}</span>
        @if ($journalEntry->energy_score !== null)
            <span class="badge">
                Energy: {{ $journalEntry->energy_score > 0 ? '+' . $journalEntry->energy_score : $journalEntry->energy_score }}
            </span>
        @endif
        <span style="margin-left: 6px;">
            {{ $journalEntry->user->name }} &middot; {{ $entryDate ?? '-' }}
        </span>
    </div>

    <h1 class="doc-title">{{ $journalEntry->title }}</h1>

    @if ($journalEntry->tags->isNotEmpty())
        <div class="tags-row">
            @foreach ($journalEntry->tags as $tag)
                <span class="tag-pill">#{{ $tag->name }}</span>
            @endforeach
        </div>
    @endif

    @if ($journalEntry->reflectionPrompt)
        <div class="box">
            <div class="box-label">Refleksi Terpandu &middot; {{ $journalEntry->reflectionPrompt->title }}</div>
            <div>{{ $journalEntry->reflectionPrompt->question }}</div>
        </div>
    @endif

    <main class="journal-body">
        {!! $contentHtml !!}
    </main>

    @if ($journalEntry->followups->isNotEmpty())
        <section>
            <div class="section-heading">Tindak Lanjut Refleksi ({{ $journalEntry->followups->count() }})</div>
            @foreach ($journalEntry->followups as $followup)
                <div class="followup-item">
                    <div class="followup-meta">
                        {{ $followup->created_at?->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H.i') }} WIB
                        @if ($followup->energy_score !== null)
                            &middot; Energy {{ $followup->energy_score > 0 ? '+' . $followup->energy_score : $followup->energy_score }}
                        @endif
                    </div>
                    <div style="white-space: pre-line;">{{ $followup->body }}</div>
                </div>
            @endforeach
        </section>
    @endif
</body>

</html>
