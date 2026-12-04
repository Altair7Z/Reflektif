<?php

namespace App\Services;

use App\Exceptions\ExternalServiceException;
use App\Models\GoogleConnection;
use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

class GoogleOAuthService
{
    /**
     * Memulai pengalihan OAuth Google menggunakan Laravel Socialite dengan scope Google Calendar.
     */
    public function redirect(): RedirectResponse
    {
        $this->ensureConfigured('authorization_url');

        /** @var AbstractProvider $provider */
        $provider = Socialite::driver('google');

        return $provider
            ->scopes(['https://www.googleapis.com/auth/calendar.events'])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
            ])
            ->redirect();
    }

    /**
     * Memvalidasi state callback lewat Socialite lalu menyimpan token terenkripsi milik user.
     */
    public function connectUserFromSocialite(User $user): GoogleConnection
    {
        $this->ensureConfigured('token_exchange');

        // Pertukaran token dan profil Google via Socialite dijalankan di luar transaksi database
        try {
            /** @var SocialiteUser $socialiteUser */
            $socialiteUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            abort(403, 'State OAuth Google tidak valid atau tidak cocok dengan sesi pengguna.');
        } catch (RequestException $exception) {
            $httpStatus = $exception instanceof ResponseException
                ? $exception->getResponse()->getStatusCode()
                : null;

            $this->failWithWarning(
                'Gagal memverifikasi otorisasi atau profil Google.',
                'Komunikasi ke endpoint Google OAuth melalui Socialite mengembalikan status gagal.',
                'token_exchange',
                'http_error',
                $httpStatus
            );
        } catch (GuzzleException) {
            $this->failWithWarning(
                'Gagal terhubung ke layanan Google OAuth.',
                'Koneksi ke endpoint Google OAuth melalui Socialite gagal.',
                'token_exchange',
                'connection_exception'
            );
        } catch (Throwable) {
            $this->failWithWarning(
                'Gagal memverifikasi otorisasi Google.',
                'Proses callback Google OAuth melalui Socialite gagal.',
                'token_exchange',
                'unexpected_error'
            );
        }

        $googleUserId = trim((string) $socialiteUser->getId());
        $accessToken = trim((string) ($socialiteUser->token ?? ''));
        $refreshToken = is_string($socialiteUser->refreshToken ?? null)
            ? trim($socialiteUser->refreshToken)
            : null;
        $expiresIn = $socialiteUser->expiresIn ?? null;

        if ($googleUserId === '' || $accessToken === '') {
            $this->failWithWarning(
                'Token akses atau identitas akun Google tidak valid.',
                'Identitas user atau access token Google OAuth dari Socialite tidak lengkap.',
                'userinfo',
                'invalid_payload'
            );
        }

        $expiresAt = is_numeric($expiresIn) && (int) $expiresIn > 0
            ? now()->addSeconds((int) $expiresIn)
            : null;

        return DB::transaction(function () use ($user, $googleUserId, $accessToken, $refreshToken, $expiresAt): GoogleConnection {
            $existing = GoogleConnection::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            $resolvedRefreshToken = ($refreshToken !== null && $refreshToken !== '')
                ? $refreshToken
                : $existing?->refresh_token_encrypted;

            if (! is_string($resolvedRefreshToken) || trim($resolvedRefreshToken) === '') {
                $this->failWithWarning(
                    'Refresh token Google tidak tersedia.',
                    'Refresh token Google OAuth tidak tersedia pada token baru maupun koneksi lama.',
                    'token_persistence',
                    'missing_refresh_token'
                );
            }

            return GoogleConnection::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'google_user_id' => $googleUserId,
                    'access_token_encrypted' => $accessToken,
                    'refresh_token_encrypted' => $resolvedRefreshToken,
                    'expires_at' => $expiresAt,
                ]
            );
        });
    }

    /**
     * Memastikan kredensial OAuth Google tersedia sebelum memanggil Socialite.
     */
    private function ensureConfigured(string $stage): void
    {
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));
        $redirectUri = trim((string) config('services.google.redirect', ''));

        if ($clientId === '' || $clientSecret === '' || $redirectUri === '') {
            $this->failWithWarning(
                'Integrasi Google OAuth belum dikonfigurasi.',
                'Konfigurasi Google OAuth belum lengkap.',
                $stage,
                'missing_configuration'
            );
        }
    }

    /**
     * Mencatat konteks diagnostik OAuth non-sensitif sebelum melempar ExternalServiceException.
     */
    private function failWithWarning(
        string $userMessage,
        string $logMessage,
        string $stage,
        string $failureReason,
        ?int $httpStatus = null,
    ): never {
        $context = [
            'service' => 'google_oauth',
            'stage' => $stage,
            'failure_reason' => $failureReason,
        ];

        if ($httpStatus !== null) {
            $context['http_status'] = $httpStatus;
        }

        Log::warning($logMessage, $context);

        throw new ExternalServiceException($userMessage);
    }
}
