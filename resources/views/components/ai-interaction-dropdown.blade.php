@props([
    'interaction',
    'open' => false,
    'variant' => 'full',
])

@php
    $isRecap = $interaction->interaction_type === 'journal_recap';
    $questionText = trim((string) ($interaction->question ?? ''));
    $compactLimit = 90;
    $fullLimit = 110;
    $isCompact = $variant === 'compact';
    $triggerLimit = $isCompact ? $compactLimit : $fullLimit;
    $isQuestionTruncated = $questionText !== '' && mb_strlen($questionText) > $triggerLimit;
    $headerSummary = $questionText !== ''
        ? \Illuminate\Support\Str::limit($questionText, $triggerLimit)
        : ($isRecap ? 'Ringkasan Journal Recall' : \App\Support\AiOutputFormatter::preview($interaction->response, $triggerLimit));
    $formattedResponse = \App\Support\AiOutputFormatter::toSafeHtml($interaction->response);
@endphp

<details class="rf-card rf-ai-card rf-ai-dropdown" @if ($open) open @endif>
    <summary class="rf-ai-dropdown-trigger {{ $isCompact ? 'p-3' : 'p-4' }} d-flex align-items-start justify-content-between gap-2">
        <div class="min-w-0 flex-grow-1">
            @if ($isCompact)
                @if ($questionText !== '')
                    <div class="small fw-bold rf-text-olive rf-ai-summary-text mb-1">
                        &ldquo;{{ $headerSummary }}&rdquo;
                    </div>
                @else
                    <div class="small fw-bold rf-text-olive mb-1">Refleksi AI Socratic</div>
                @endif
                <div class="rf-text-subtle" style="font-size: 0.72rem;">
                    {{ $interaction->created_at?->translatedFormat('d M Y, H.i') ?? 'Baru saja' }}
                </div>
            @else
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="{{ $isRecap ? 'rf-badge-olive' : 'rf-badge-neutral' }}">
                        {{ $isRecap ? 'Ringkasan Recall' : 'AI Socratic Partner' }}
                    </span>
                    <span class="rf-text-subtle small">
                        {{ $interaction->created_at?->translatedFormat('d M Y, H.i') }}
                        @if ($interaction->model)
                            &middot; {{ $interaction->model }}
                        @endif
                    </span>
                </div>
                <div class="small fw-semibold rf-ai-summary-text">
                    {{ $headerSummary }}
                </div>
            @endif
        </div>

        <span class="rf-ai-chevron pt-1" aria-hidden="true">
            <i class="fa-solid fa-chevron-down small"></i>
        </span>
    </summary>

    <div class="{{ $isCompact ? 'p-3' : 'p-4' }}">
        @if ($questionText !== '' && (! $isCompact || $isQuestionTruncated))
            <div class="rf-card-soft p-3 mb-3 rf-ai-card">
                <div class="rf-text-subtle small mb-1">Pertanyaan Refleksi Kamu</div>
                <p class="small fw-semibold mb-0 rf-ai-question">{{ $questionText }}</p>
            </div>
        @endif

        <div class="rf-ai-content small {{ $isCompact ? 'lh-base' : 'lh-lg' }} mb-0">
            {!! $formattedResponse !!}
        </div>
    </div>
</details>
