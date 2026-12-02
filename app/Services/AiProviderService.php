<?php

namespace App\Services;

use App\Exceptions\ExternalServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiProviderService
{
    /**
     * Mengirim permintaan AI keluar secara sinkron dan memastikan respons aman sebelum disimpan.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{response: string, model: string}
     */
    public function requestCompletion(string $interactionType, array $messages): array
    {
        $endpoint = trim((string) config('services.ai.endpoint', ''));
        $apiKey = trim((string) config('services.ai.api_key', ''));
        $configuredModel = trim((string) config('services.ai.model', ''));

        if ($endpoint === '' || $apiKey === '' || $configuredModel === '') {
            $this->failWithWarning(
                'Layanan AI belum dikonfigurasi oleh sistem.',
                'Layanan AI belum dikonfigurasi lengkap.',
                $interactionType,
                'missing_configuration'
            );
        }

        try {
            $httpResponse = Http::timeout(15)
                ->acceptJson()
                ->withToken($apiKey)
                ->post($endpoint, [
                    'model' => $configuredModel,
                    'messages' => $messages,
                ]);
        } catch (ConnectionException) {
            $this->failWithWarning(
                'Gagal menghubungi layanan AI. Silakan coba lagi nanti.',
                'Koneksi ke layanan AI gagal.',
                $interactionType,
                'connection_exception'
            );
        }

        $upstreamRequestId = trim((string) $httpResponse->header('X-Request-Id')) ?: null;

        if (! $httpResponse->successful()) {
            $this->failWithWarning(
                'Layanan AI menolak atau gagal memproses permintaan.',
                'Layanan AI mengembalikan status HTTP gagal.',
                $interactionType,
                'http_error',
                $httpResponse->status(),
                $upstreamRequestId
            );
        }

        $text = $this->extractTextResponse($httpResponse->json());

        if ($text === null || trim($text) === '') {
            $this->failWithWarning(
                'Respons layanan AI tidak valid atau kosong.',
                'Respons layanan AI kosong atau tidak valid.',
                $interactionType,
                'invalid_payload',
                $httpResponse->status(),
                $upstreamRequestId
            );
        }

        $actualModel = $httpResponse->json('model');
        $resolvedModel = is_string($actualModel) && trim($actualModel) !== ''
            ? Str::limit(trim($actualModel), 100, '')
            : Str::limit($configuredModel, 100, '');

        return [
            'response' => trim($text),
            'model' => $resolvedModel,
        ];
    }

    private function extractTextResponse(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $candidates = [
            data_get($payload, 'response'),
            data_get($payload, 'output'),
            data_get($payload, 'choices.0.message.content'),
            data_get($payload, 'candidates.0.content.parts.0.text'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return $candidate;
            }
        }

        $messageContent = data_get($payload, 'choices.0.message.content');
        if (is_array($messageContent)) {
            $parts = collect($messageContent)
                ->map(fn (mixed $part): ?string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : null)
                ->filter(fn (?string $text): bool => $text !== null && trim($text) !== '')
                ->implode("\n");

            if (trim($parts) !== '') {
                return $parts;
            }
        }

        return null;
    }

    /**
     * Mencatat konteks diagnostik non-sensitif sebelum melempar ExternalServiceException.
     */
    private function failWithWarning(
        string $userMessage,
        string $logMessage,
        string $interactionType,
        string $failureReason,
        ?int $httpStatus = null,
        ?string $upstreamRequestId = null,
    ): never {
        // Hanya mencatat metadata operasional aman; API key, prompt, dan isi jurnal tidak pernah dicatat
        $context = [
            'service' => 'ai',
            'interaction_type' => $interactionType,
            'failure_reason' => $failureReason,
        ];

        if ($httpStatus !== null) {
            $context['http_status'] = $httpStatus;
        }

        if ($upstreamRequestId !== null) {
            $context['upstream_request_id'] = Str::limit($upstreamRequestId, 120, '');
        }

        Log::warning($logMessage, $context);

        throw new ExternalServiceException($userMessage);
    }
}
