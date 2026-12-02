<?php

namespace App\Services;

use App\Models\Agenda;
use App\Models\GoogleConnection;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleCalendarService
{
    /**
     * Membuat atau memperbarui event pada Google Calendar utama milik pengguna.
     * Panggilan HTTP dijalankan di luar transaksi database dan gagal secara aman.
     *
     * @return array{sync_status: string, event_id: ?string, message: ?string}
     */
    public function syncAgenda(User $user, Agenda $agenda): array
    {
        $user->loadMissing('googleConnection');
        $connection = $user->googleConnection;

        if ($connection === null) {
            return [
                'sync_status' => 'local',
                'event_id' => $agenda->google_event_id,
                'message' => null,
            ];
        }

        $calendarUrl = rtrim(trim((string) config('services.google.calendar_url', '')), '/');
        if ($calendarUrl === '') {
            $this->logSafeWarning('sync', 'missing_configuration', $agenda->id);

            return [
                'sync_status' => 'failed',
                'event_id' => $agenda->google_event_id,
                'message' => 'Konfigurasi API Google Calendar belum lengkap. Agenda tetap tersimpan secara lokal.',
            ];
        }

        $accessToken = $this->resolveValidAccessToken($connection);
        if ($accessToken === null) {
            return [
                'sync_status' => 'failed',
                'event_id' => $agenda->google_event_id,
                'message' => 'Sesi Google berakhir dan gagal diperbarui. Silakan hubungkan ulang akun Google di Pengaturan.',
            ];
        }

        $payload = $this->buildEventPayload($agenda);
        $isUpdate = is_string($agenda->google_event_id) && $agenda->google_event_id !== '';
        $endpoint = $isUpdate
            ? $calendarUrl.'/calendars/primary/events/'.rawurlencode($agenda->google_event_id)
            : $calendarUrl.'/calendars/primary/events';

        $response = $this->sendCalendarRequest($isUpdate ? 'PATCH' : 'POST', $endpoint, $accessToken, $payload, $agenda->id);

        if ($response !== null && $response->status() === 401) {
            $refreshedToken = $this->refreshAccessToken($connection);
            if ($refreshedToken !== null) {
                $response = $this->sendCalendarRequest($isUpdate ? 'PATCH' : 'POST', $endpoint, $refreshedToken, $payload, $agenda->id);
            }
        }

        if ($response === null) {
            return [
                'sync_status' => 'failed',
                'event_id' => $agenda->google_event_id,
                'message' => 'Gagal terhubung ke Google Calendar. Agenda tetap tersimpan secara lokal.',
            ];
        }

        if ($response->status() === 403) {
            $this->logSafeWarning('sync', 'insufficient_scope', $agenda->id, 403);

            return [
                'sync_status' => 'failed',
                'event_id' => $agenda->google_event_id,
                'message' => 'Izin Google Calendar belum aktif. Hubungkan ulang akun Google melalui menu Pengaturan.',
            ];
        }

        if (! $response->successful()) {
            $this->logSafeWarning('sync', 'http_error', $agenda->id, $response->status());

            return [
                'sync_status' => 'failed',
                'event_id' => $agenda->google_event_id,
                'message' => 'Google Calendar menolak sinkronisasi sementara. Agenda tetap tersimpan secara lokal.',
            ];
        }

        $eventId = $response->json('id');
        if (! is_string($eventId) || trim($eventId) === '') {
            $this->logSafeWarning('sync', 'invalid_payload', $agenda->id, $response->status());

            return [
                'sync_status' => 'failed',
                'event_id' => $agenda->google_event_id,
                'message' => 'Respons Google Calendar tidak lengkap. Agenda tetap tersimpan secara lokal.',
            ];
        }

        return [
            'sync_status' => 'synced',
            'event_id' => trim($eventId),
            'message' => null,
        ];
    }

    /**
     * Menghapus event pada Google Calendar saat agenda dihapus oleh pemilik (best-effort).
     */
    public function deleteEvent(User $user, string $googleEventId, int $agendaId): bool
    {
        $user->loadMissing('googleConnection');
        $connection = $user->googleConnection;

        if ($connection === null) {
            return false;
        }

        $calendarUrl = rtrim(trim((string) config('services.google.calendar_url', '')), '/');
        if ($calendarUrl === '') {
            return false;
        }

        $accessToken = $this->resolveValidAccessToken($connection);
        if ($accessToken === null) {
            return false;
        }

        $endpoint = $calendarUrl.'/calendars/primary/events/'.rawurlencode($googleEventId);
        $response = $this->sendCalendarRequest('DELETE', $endpoint, $accessToken, [], $agendaId);

        if ($response !== null && $response->status() === 401) {
            $refreshedToken = $this->refreshAccessToken($connection);
            if ($refreshedToken !== null) {
                $response = $this->sendCalendarRequest('DELETE', $endpoint, $refreshedToken, [], $agendaId);
            }
        }

        if ($response === null) {
            return false;
        }

        if ($response->successful() || in_array($response->status(), [404, 410], true)) {
            return true;
        }

        $this->logSafeWarning('delete', 'http_error', $agendaId, $response->status());

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEventPayload(Agenda $agenda): array
    {
        $periodLabel = $agenda->period === 'weekly' ? 'Agenda Mingguan' : 'Agenda Hari Ini';
        $dateString = ($agenda->scheduled_date ?? now('Asia/Jakarta'))->format('Y-m-d');

        $payload = [
            'summary' => $agenda->title,
            'description' => $periodLabel.' · Dibuat di Reflektif',
        ];

        $rawTime = trim((string) ($agenda->scheduled_time ?? ''));
        if ($rawTime !== '') {
            $hhmm = substr($rawTime, 0, 5);
            $startAt = Carbon::createFromFormat('Y-m-d H:i', $dateString.' '.$hhmm, 'Asia/Jakarta');
            if ($startAt !== false) {
                $endAt = $startAt->copy()->addHour();
                $payload['start'] = [
                    'dateTime' => $startAt->toIso8601String(),
                    'timeZone' => 'Asia/Jakarta',
                ];
                $payload['end'] = [
                    'dateTime' => $endAt->toIso8601String(),
                    'timeZone' => 'Asia/Jakarta',
                ];

                return $payload;
            }
        }

        $payload['start'] = ['date' => $dateString];
        $payload['end'] = [
            'date' => Carbon::parse($dateString, 'Asia/Jakarta')->addDay()->format('Y-m-d'),
        ];

        return $payload;
    }

    private function resolveValidAccessToken(GoogleConnection $connection): ?string
    {
        if ($connection->expires_at === null || $connection->expires_at->gt(now()->addMinute())) {
            $currentToken = trim((string) $connection->access_token_encrypted);

            return $currentToken !== '' ? $currentToken : null;
        }

        return $this->refreshAccessToken($connection);
    }

    private function refreshAccessToken(GoogleConnection $connection): ?string
    {
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));
        $tokenUrl = trim((string) config('services.google.token_url', ''));
        $refreshToken = trim((string) $connection->refresh_token_encrypted);

        if ($clientId === '' || $clientSecret === '' || $tokenUrl === '' || $refreshToken === '') {
            return null;
        }

        try {
            $response = Http::timeout(15)
                ->asForm()
                ->acceptJson()
                ->post($tokenUrl, [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'refresh_token' => $refreshToken,
                    'grant_type' => 'refresh_token',
                ]);
        } catch (ConnectionException) {
            $this->logSafeWarning('token_refresh', 'connection_exception');

            return null;
        }

        if (! $response->successful()) {
            $this->logSafeWarning('token_refresh', 'http_error', null, $response->status());

            return null;
        }

        $newAccessToken = $response->json('access_token');
        $expiresIn = $response->json('expires_in');

        if (! is_string($newAccessToken) || trim($newAccessToken) === '') {
            $this->logSafeWarning('token_refresh', 'invalid_payload', null, $response->status());

            return null;
        }

        $connection->forceFill([
            'access_token_encrypted' => trim($newAccessToken),
            'expires_at' => is_numeric($expiresIn) && (int) $expiresIn > 0
                ? now()->addSeconds((int) $expiresIn)
                : $connection->expires_at,
        ])->save();

        return trim($newAccessToken);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendCalendarRequest(
        string $method,
        string $endpoint,
        string $accessToken,
        array $payload,
        int $agendaId,
    ): ?Response {
        try {
            $pending = Http::timeout(15)
                ->acceptJson()
                ->withToken($accessToken);

            return match ($method) {
                'POST' => $pending->post($endpoint, $payload),
                'PATCH' => $pending->patch($endpoint, $payload),
                'DELETE' => $pending->delete($endpoint),
                default => null,
            };
        } catch (ConnectionException) {
            $this->logSafeWarning(strtolower($method), 'connection_exception', $agendaId);

            return null;
        }
    }

    private function logSafeWarning(
        string $stage,
        string $failureReason,
        ?int $agendaId = null,
        ?int $httpStatus = null,
    ): void {
        $context = [
            'service' => 'google_calendar',
            'stage' => $stage,
            'failure_reason' => $failureReason,
        ];

        if ($agendaId !== null) {
            $context['agenda_id'] = $agendaId;
        }

        if ($httpStatus !== null) {
            $context['http_status'] = $httpStatus;
        }

        Log::warning('Kegagalan sinkronisasi Google Calendar.', $context);
    }
}
