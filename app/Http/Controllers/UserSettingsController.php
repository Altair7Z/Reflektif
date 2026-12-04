<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserPasswordRequest;
use App\Http\Requests\UpdateUserSettingsRequest;
use App\Models\JournalEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class UserSettingsController extends Controller
{
    /**
     * Menampilkan halaman pengaturan notifikasi recall dan status koneksi Google akun pengguna.
     */
    public function edit(Request $request): View
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $user = $request->user()->loadMissing('googleConnection');

        return view('users.pengaturan-recall', [
            'user' => $user,
            'googleConnection' => $user->googleConnection,
        ]);
    }

    /**
     * Memperbarui preferensi notifikasi recall dan profil dasar milik akun yang login.
     */
    public function update(UpdateUserSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $oldAvatar = $user->avatar;
        $storedAvatarPath = null;
        $attributes = [];

        if (array_key_exists('journal_recall_notifications_enabled', $validated)) {
            $attributes['journal_recall_notifications_enabled'] = (bool) $validated['journal_recall_notifications_enabled'];
        }

        if (array_key_exists('name', $validated)) {
            $attributes['name'] = $validated['name'];
        }

        if (array_key_exists('username', $validated)) {
            $attributes['username'] = $validated['username'];
        }

        if (array_key_exists('bio', $validated)) {
            $attributes['bio'] = $validated['bio'];
        }

        if ($request->hasFile('avatar')) {
            $storedAvatarPath = $request->file('avatar')->store('avatars', 'public');
            $attributes['avatar'] = $storedAvatarPath;
        } elseif ($request->boolean('remove_avatar')) {
            $attributes['avatar'] = null;
        }

        if ($attributes !== []) {
            $user->update($attributes);

            $shouldDeleteOldAvatar = is_string($oldAvatar)
                && str_starts_with($oldAvatar, 'avatars/')
                && ($storedAvatarPath !== null || $request->boolean('remove_avatar'))
                && $oldAvatar !== $storedAvatarPath;

            if ($shouldDeleteOldAvatar) {
                Storage::disk('public')->delete($oldAvatar);
            }
        }

        return redirect()->route('settings.recall.edit')
            ->with('success', 'Pengaturan pengguna berhasil disimpan.');
    }

    /**
     * Memperbarui password akun member setelah verifikasi password saat ini.
     */
    public function updatePassword(UpdateUserPasswordRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->validated()['password'],
        ]);

        // Rotasi session ID setelah pergantian kredensial untuk menjaga keamanan sesi aktif
        $request->session()->regenerate();

        return redirect()->route('settings.recall.edit')
            ->with('settings_tab', 'keamanan')
            ->with('success', 'Password akun berhasil diperbarui.');
    }
}
