<?php

namespace App\Http\Controllers;

use App\Exceptions\ExternalServiceException;
use App\Http\Requests\GoogleCallbackRequest;
use App\Models\JournalEntry;
use App\Services\GoogleOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleConnectionController extends Controller
{
    private const SESSION_USER_KEY = 'google_oauth_user_id';

    public function __construct(
        private readonly GoogleOAuthService $googleOAuthService,
    ) {}

    /**
     * Menampilkan status koneksi Google akun pengguna tanpa memaparkan token.
     */
    public function show(Request $request): View
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $user = $request->user()->loadMissing('googleConnection');

        return view('users.pengaturan-recall', [
            'user' => $user,
            'googleConnection' => $user->googleConnection,
            'activeTab' => 'calendar',
        ]);
    }

    /**
     * Memulai alur OAuth Google menggunakan Laravel Socialite dengan pengikatan sesi pengguna.
     */
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $request->session()->put(self::SESSION_USER_KEY, $request->user()->id);

        try {
            return $this->googleOAuthService->redirect();
        } catch (ExternalServiceException $exception) {
            $request->session()->forget(self::SESSION_USER_KEY);

            return redirect()->route('settings.recall.edit')
                ->with('settings_tab', 'calendar')
                ->withErrors(['google' => $exception->getMessage()]);
        }
    }

    /**
     * Memvalidasi state callback OAuth lewat Socialite lalu menyimpan token Google terenkripsi per pengguna.
     */
    public function callback(GoogleCallbackRequest $request): RedirectResponse
    {
        $expectedUserId = $request->session()->pull(self::SESSION_USER_KEY);

        $validated = $request->validated();
        $user = $request->user();

        if ((int) $expectedUserId !== $user->id) {
            $request->session()->forget('state');
            abort(403, 'State OAuth Google tidak valid atau tidak cocok dengan sesi pengguna.');
        }

        if (! empty($validated['error']) || empty($validated['code'])) {
            $request->session()->forget('state');

            return redirect()->route('settings.recall.edit')
                ->with('settings_tab', 'calendar')
                ->withErrors(['google' => 'Otorisasi akun Google dibatalkan atau gagal.']);
        }

        try {
            $this->googleOAuthService->connectUserFromSocialite($user);
        } catch (ExternalServiceException $exception) {
            return redirect()->route('settings.recall.edit')
                ->with('settings_tab', 'calendar')
                ->withErrors(['google' => $exception->getMessage()]);
        }

        return redirect()->route('settings.recall.edit')
            ->with('settings_tab', 'calendar')
            ->with('success', 'Akun Google berhasil dihubungkan.');
    }
}
