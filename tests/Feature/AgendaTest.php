<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\GoogleConnection;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $username, string $roleName, string $accountStatus = 'active'): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $accountStatus,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function configureFakeGoogle(): void
    {
        config()->set('services.google', [
            'client_id' => 'fake-client-id',
            'client_secret' => 'fake-client-secret',
            'redirect' => 'http://localhost/settings/google/callback',
            'auth_url' => 'https://accounts.google.test/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.google.test/token',
            'userinfo_url' => 'https://openidconnect.google.test/v1/userinfo',
            'calendar_url' => 'https://www.googleapis.test/calendar/v3',
        ]);
    }

    public function test_guest_and_non_member_cannot_access_agenda_endpoints(): void
    {
        $admin = $this->createUserWithRole('agenda_admin', 'admin');

        $this->post(route('agendas.store'), [
            'title' => 'Coba tanpa login',
            'period' => 'daily',
        ])->assertRedirect(route('login'));

        $this->actingAs($admin)
            ->post(route('agendas.store'), [
                'title' => 'Admin bukan member',
                'period' => 'daily',
            ])
            ->assertForbidden();
    }

    public function test_member_can_manage_daily_and_weekly_agendas_with_ownership_guards_and_wib_views(): void
    {
        $owner = $this->createUserWithRole('agenda_owner', 'member');
        $other = $this->createUserWithRole('agenda_other', 'member');

        $this->actingAs($owner)
            ->from(route('dashboard'))
            ->post(route('agendas.store'), [
                'agenda_form' => '1',
                'title' => 'Tugas TEFA Harian',
                'period' => 'daily',
                'scheduled_date' => '2026-11-30',
                'scheduled_time' => '09:30',
                'user_id' => $other->id,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $this->actingAs($owner)
            ->from(route('journals.create'))
            ->post(route('agendas.store'), [
                'agenda_form' => '1',
                'title' => 'Bangun Pagi Konsisten',
                'period' => 'weekly',
            ])
            ->assertRedirect(route('journals.create'))
            ->assertSessionHas('success');

        $dailyAgenda = Agenda::where('title', 'Tugas TEFA Harian')->firstOrFail();
        $this->assertSame($owner->id, $dailyAgenda->user_id);
        $this->assertSame('local', $dailyAgenda->google_sync_status);
        $this->assertFalse($dailyAgenda->is_completed);

        Model::preventLazyLoading();

        try {
            $dashboardResponse = $this->actingAs($owner)->get(route('dashboard'))->assertOk();
            $dashboardResponse->assertSee('WIB', false);
            $dashboardResponse->assertSee('Tugas TEFA Harian', false);
            $dashboardResponse->assertSee('Bangun Pagi Konsisten', false);
            $dashboardResponse->assertSee('09.30 WIB', false);

            $editorResponse = $this->actingAs($owner)->get(route('journals.create'))->assertOk();
            $editorResponse->assertSee('Tugas TEFA Harian', false);
            $editorResponse->assertSee('Bangun Pagi Konsisten', false);
        } finally {
            Model::preventLazyLoading(false);
        }

        // Pemilik lain tidak dapat toggle, sync, atau hapus agenda
        $this->actingAs($other)->patch(route('agendas.toggle', $dailyAgenda))->assertForbidden();
        $this->actingAs($other)->post(route('agendas.sync', $dailyAgenda))->assertForbidden();
        $this->actingAs($other)->delete(route('agendas.destroy', $dailyAgenda))->assertForbidden();

        // Pemilik sah dapat toggle dan menghapus agenda
        $this->actingAs($owner)
            ->patch(route('agendas.toggle', $dailyAgenda))
            ->assertRedirect();
        $this->assertTrue($dailyAgenda->fresh()->is_completed);

        $this->actingAs($owner)
            ->delete(route('agendas.destroy', $dailyAgenda))
            ->assertRedirect();
        $this->assertDatabaseMissing('agendas', ['id' => $dailyAgenda->id]);
    }

    public function test_google_oauth_requests_calendar_scope_and_agenda_syncs_and_deletes_via_calendar_api(): void
    {
        $this->configureFakeGoogle();

        Http::fake([
            'https://oauth2.google.test/token' => Http::response([
                'access_token' => 'fresh-calendar-access-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.test/calendar/v3/calendars/primary/events' => Http::response([
                'id' => 'gcal-evt-20261130',
            ], 200),
            'https://www.googleapis.test/calendar/v3/calendars/primary/events/gcal-evt-20261130' => Http::response([], 204),
        ]);

        $member = $this->createUserWithRole('agenda_gcal_user', 'member');

        // Pastikan OAuth authorization URL meminta scope calendar.events
        $redirectResponse = $this->actingAs($member)
            ->post(route('settings.google.redirect'))
            ->assertRedirect();

        parse_str((string) parse_url((string) $redirectResponse->headers->get('Location'), PHP_URL_QUERY), $authQuery);
        $this->assertStringContainsString('https://www.googleapis.com/auth/calendar.events', (string) ($authQuery['scope'] ?? ''));

        // Simpan koneksi dengan access token yang sudah kedaluwarsa agar mekanisme refresh token ikut teruji
        GoogleConnection::create([
            'user_id' => $member->id,
            'google_user_id' => 'google-uid-calendar-1',
            'access_token_encrypted' => 'expired-access-token',
            'refresh_token_encrypted' => 'valid-refresh-token',
            'expires_at' => now()->subMinutes(10),
        ]);

        $this->actingAs($member)
            ->post(route('agendas.store'), [
                'agenda_form' => '1',
                'title' => 'Sesi Refleksi CBT',
                'period' => 'daily',
                'scheduled_date' => '2026-11-30',
                'scheduled_time' => '14:00',
                'sync_to_google' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $agenda = Agenda::where('title', 'Sesi Refleksi CBT')->firstOrFail();
        $this->assertSame('synced', $agenda->google_sync_status);
        $this->assertSame('gcal-evt-20261130', $agenda->google_event_id);

        Http::assertSent(function ($request): bool {
            if ($request->url() !== 'https://www.googleapis.test/calendar/v3/calendars/primary/events') {
                return false;
            }

            $data = $request->data();

            return $request->hasHeader('Authorization', 'Bearer fresh-calendar-access-token')
                && ($data['summary'] ?? null) === 'Sesi Refleksi CBT'
                && ($data['start']['timeZone'] ?? null) === 'Asia/Jakarta';
        });

        $this->actingAs($member)
            ->delete(route('agendas.destroy', $agenda))
            ->assertRedirect();

        $this->assertDatabaseMissing('agendas', ['id' => $agenda->id]);

        Http::assertSent(fn ($request): bool => $request->method() === 'DELETE'
            && $request->url() === 'https://www.googleapis.test/calendar/v3/calendars/primary/events/gcal-evt-20261130');
    }

    public function test_agenda_remains_saved_locally_when_google_calendar_api_fails(): void
    {
        $this->configureFakeGoogle();

        Http::fake([
            'https://www.googleapis.test/calendar/v3/calendars/primary/events' => Http::response([
                'error' => ['message' => 'Insufficient Permission'],
            ], 403),
        ]);

        $member = $this->createUserWithRole('agenda_gcal_fail', 'member');

        GoogleConnection::create([
            'user_id' => $member->id,
            'google_user_id' => 'google-uid-calendar-2',
            'access_token_encrypted' => 'valid-access-token',
            'refresh_token_encrypted' => 'valid-refresh-token',
            'expires_at' => now()->addHour(),
        ]);

        $this->actingAs($member)
            ->post(route('agendas.store'), [
                'agenda_form' => '1',
                'title' => 'Agenda Tetap Aman',
                'period' => 'weekly',
                'sync_to_google' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('google');

        $agenda = Agenda::where('title', 'Agenda Tetap Aman')->firstOrFail();
        $this->assertSame('failed', $agenda->google_sync_status);
        $this->assertNull($agenda->google_event_id);
    }
}
