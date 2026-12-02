<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountStatusService
{
    public const string LOGIN_FAILED_MESSAGE = 'Email atau password tidak dapat digunakan untuk masuk.';

    public const string SESSION_BLOCKED_MESSAGE = 'Sesi tidak dapat dilanjutkan atau akun tidak aktif. Silakan masuk kembali.';

    /**
     * Mengevaluasi status akun pengguna secara fail-closed dan memulihkan suspend yang kedaluwarsa.
     */
    public function evaluateAndSyncStatus(User $user): bool
    {
        return match ($user->account_status) {
            // Akun active & restricted diizinkan login dan mempertahankan sesi; pembatasan aksi komunitas
            // untuk restricted ditegakkan oleh Policy dan Form Request pada fitur terkait.
            'active', 'restricted' => true,
            'suspended' => $this->resolveExpiredSuspension($user),
            'banned' => false,
            default => false,
        };
    }

    /**
     * Mengakhiri sesi autentikasi pengguna tanpa meninggalkan jejak url.intended.
     */
    public function invalidateSession(Request $request): void
    {
        Auth::logout();

        if ($request->hasSession()) {
            $request->session()->forget('url.intended');
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    private function resolveExpiredSuspension(User $user): bool
    {
        if ($user->suspended_until !== null && $user->suspended_until->isPast()) {
            // Pulihkan status menjadi active tanpa mengubah atau menghapus riwayat moderation_actions
            $user->forceFill([
                'account_status' => 'active',
                'suspended_until' => null,
            ])->save();

            return true;
        }

        return false;
    }
}
