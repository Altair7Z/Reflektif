<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAgendaRequest;
use App\Models\Agenda;
use App\Services\GoogleCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AgendaController extends Controller
{
    public function __construct(
        private readonly GoogleCalendarService $googleCalendarService,
    ) {}

    /**
     * Menyimpan agenda manual baru milik pengguna dan menyinkronkannya ke Google Calendar bila diminta.
     */
    public function store(StoreAgendaRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user()->loadMissing('googleConnection');

        $scheduledDate = $validated['scheduled_date'] ?? (
            $validated['period'] === 'daily' || ! empty($validated['scheduled_time'])
                ? now('Asia/Jakarta')->toDateString()
                : null
        );

        $agenda = DB::transaction(function () use ($user, $validated, $scheduledDate): Agenda {
            $agenda = new Agenda([
                'title' => $validated['title'],
                'period' => $validated['period'],
                'scheduled_date' => $scheduledDate,
                'scheduled_time' => $validated['scheduled_time'] ?? null,
            ]);

            $agenda->forceFill([
                'user_id' => $user->id,
                'is_completed' => false,
                'google_sync_status' => 'local',
            ])->save();

            return $agenda;
        });

        $wantsGoogleSync = $request->boolean('sync_to_google', false);
        if (! $wantsGoogleSync) {
            return back()->with('success', 'Agenda berhasil ditambahkan.');
        }

        if ($user->googleConnection === null) {
            return back()->with(
                'success',
                'Agenda berhasil ditambahkan secara lokal. Hubungkan akun Google di Pengaturan bila ingin sinkron ke Google Calendar.'
            );
        }

        // Panggilan API Google Calendar dijalankan di luar transaksi database
        $syncResult = $this->googleCalendarService->syncAgenda($user, $agenda);

        $agenda->forceFill([
            'google_event_id' => $syncResult['event_id'],
            'google_sync_status' => $syncResult['sync_status'],
        ])->save();

        if ($syncResult['sync_status'] === 'synced') {
            return back()->with('success', 'Agenda berhasil ditambahkan dan disinkronkan ke Google Calendar.');
        }

        return back()
            ->with('success', 'Agenda berhasil ditambahkan secara lokal.')
            ->withErrors(['google' => $syncResult['message'] ?? 'Sinkronisasi ke Google Calendar gagal.']);
    }

    /**
     * Mengubah status selesai/belum selesai agenda milik pengguna.
     */
    public function toggle(Request $request, Agenda $agenda): RedirectResponse
    {
        Gate::authorize('update', $agenda);

        $agenda->forceFill([
            'is_completed' => ! $agenda->is_completed,
        ])->save();

        return back()->with(
            'success',
            $agenda->is_completed ? 'Agenda ditandai selesai.' : 'Agenda dibuka kembali.'
        );
    }

    /**
     * Menyinkronkan atau memperbarui agenda tertentu ke Google Calendar milik pengguna.
     */
    public function sync(Request $request, Agenda $agenda): RedirectResponse
    {
        Gate::authorize('update', $agenda);

        $user = $request->user()->loadMissing('googleConnection');
        if ($user->googleConnection === null) {
            return back()->withErrors([
                'google' => 'Hubungkan akun Google di menu Pengaturan terlebih dahulu untuk sinkronisasi Google Calendar.',
            ]);
        }

        $syncResult = $this->googleCalendarService->syncAgenda($user, $agenda);

        $agenda->forceFill([
            'google_event_id' => $syncResult['event_id'],
            'google_sync_status' => $syncResult['sync_status'],
        ])->save();

        if ($syncResult['sync_status'] === 'synced') {
            return back()->with('success', 'Agenda berhasil disinkronkan ke Google Calendar.');
        }

        return back()->withErrors([
            'google' => $syncResult['message'] ?? 'Gagal menyinkronkan agenda ke Google Calendar.',
        ]);
    }

    /**
     * Menghapus agenda milik pengguna beserta event Google Calendar terkait jika ada.
     */
    public function destroy(Request $request, Agenda $agenda): RedirectResponse
    {
        Gate::authorize('delete', $agenda);

        $user = $request->user();
        if (is_string($agenda->google_event_id) && $agenda->google_event_id !== '') {
            $this->googleCalendarService->deleteEvent($user, $agenda->google_event_id, $agenda->id);
        }

        DB::transaction(function () use ($agenda): void {
            $agenda->delete();
        });

        return back()->with('success', 'Agenda berhasil dihapus.');
    }
}
