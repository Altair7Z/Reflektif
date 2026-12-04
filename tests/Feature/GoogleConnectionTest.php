<?php

namespace Tests\Feature;

use App\Models\GoogleConnection;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Tests\TestCase;

class GoogleConnectionTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(string $username, string $accountStatus = 'active'): User
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => $username,
            'account_status' => $accountStatus,
        ]);
        $user->roles()->attach($memberRole->id);

        return $user;
    }

    private function configureFakeGoogle(): void
    {
        config()->set('services.google', [
            'client_id' => 'fake-client-id',
            'client_secret' => 'fake-client-secret',
            'redirect' => 'http://localhost/settings/google/callback',
        ]);
    }

    public function test_unconfigured_google_returns_controlled_error_without_network_call(): void
    {
        Http::fake();
        config()->set('services.google', [
            'client_id' => null,
            'client_secret' => null,
            'redirect' => null,
        ]);

        $member = $this->createMember('google_unconfigured');

        $this->actingAs($member)
            ->post(route('settings.google.redirect'))
            ->assertRedirect(route('settings.recall.edit'))
            ->assertSessionHasErrors('google')
            ->assertSessionMissing('google_oauth_user_id');

        Http::assertNothingSent();
    }

    public function test_oauth_connect_and_callback_validates_state_encrypts_tokens_and_updates_single_record(): void
    {
        $this->configureFakeGoogle();

        $member = $this->createMember('google_owner');
        $other = $this->createMember('google_other');

        $redirectResponse = $this->actingAs($member)
            ->post(route('settings.google.redirect'))
            ->assertRedirect();

        $targetUrl = $redirectResponse->headers->get('Location');
        $this->assertIsString($targetUrl);
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth?', $targetUrl);

        parse_str((string) parse_url($targetUrl, PHP_URL_QUERY), $queryParams);
        $issuedState = $queryParams['state'] ?? null;
        $this->assertIsString($issuedState);
        $this->assertStringContainsString('https://www.googleapis.com/auth/calendar.events', (string) ($queryParams['scope'] ?? ''));
        $this->assertSame('offline', $queryParams['access_type'] ?? null);
        $this->assertSame('consent', $queryParams['prompt'] ?? null);

        // User lain tidak bisa membajak callback dengan state sesi user pertama
        $this->actingAs($other)
            ->withSession([
                'state' => $issuedState,
                'google_oauth_user_id' => $member->id,
            ])
            ->get(route('settings.google.callback', [
                'state' => $issuedState,
                'code' => 'auth-code-1',
            ]))
            ->assertForbidden();

        Socialite::fake('google', SocialiteTwoUser::fake([
            'id' => 'google-uid-999',
            'token' => 'secret-access-token-123',
            'refreshToken' => 'secret-refresh-token-456',
            'expiresIn' => 3600,
        ]));

        // Pemilik asli menyelesaikan callback melalui Socialite; spoofed user_id pada query diabaikan
        $this->actingAs($member)
            ->withSession([
                'state' => $issuedState,
                'google_oauth_user_id' => $member->id,
            ])
            ->get(route('settings.google.callback', [
                'state' => $issuedState,
                'code' => 'auth-code-1',
                'user_id' => $other->id,
            ]))
            ->assertRedirect(route('settings.recall.edit'))
            ->assertSessionHas('success');

        $this->assertStringNotContainsString('secret-access-token-123', (string) session('success'));
        $this->assertStringNotContainsString('secret-refresh-token-456', (string) session('success'));

        $connection = GoogleConnection::where('user_id', $member->id)->firstOrFail();
        $this->assertSame('google-uid-999', $connection->google_user_id);
        $this->assertSame('secret-access-token-123', $connection->access_token_encrypted);
        $this->assertSame('secret-refresh-token-456', $connection->refresh_token_encrypted);

        // Token tersimpan terenkripsi di DB dan tersembunyi dari serialization
        $rawRow = DB::table('google_connections')->where('id', $connection->id)->first();
        $this->assertNotSame('secret-access-token-123', $rawRow->access_token_encrypted);
        $this->assertNotSame('secret-refresh-token-456', $rawRow->refresh_token_encrypted);
        $this->assertArrayNotHasKey('access_token_encrypted', $connection->toArray());
        $this->assertArrayNotHasKey('refresh_token_encrypted', $connection->toArray());

        // Koneksi ulang memperbarui record milik user (tidak duplikat) dan mempertahankan refresh token jika tidak dikirim lagi
        $reAuth = $this->actingAs($member)->post(route('settings.google.redirect'))->assertRedirect();
        $this->assertSame('https://socialite.fake/google/authorize', $reAuth->headers->get('Location'));

        Socialite::fake('google', SocialiteTwoUser::fake([
            'id' => 'google-uid-999',
            'token' => 'secret-access-token-new',
            'refreshToken' => null,
            'expiresIn' => 3600,
        ]));

        $this->actingAs($member)
            ->withSession([
                'state' => 'reauth-state',
                'google_oauth_user_id' => $member->id,
            ])
            ->get(route('settings.google.callback', [
                'state' => 'reauth-state',
                'code' => 'auth-code-2',
            ]))
            ->assertRedirect(route('settings.recall.edit'))
            ->assertSessionHas('settings_tab', 'calendar');

        $this->assertSame(1, GoogleConnection::where('user_id', $member->id)->count());
        $connection->refresh();
        $this->assertSame('secret-access-token-new', $connection->access_token_encrypted);
        $this->assertSame('secret-refresh-token-456', $connection->refresh_token_encrypted);

        $statusView = $this->actingAs($member)
            ->get(route('settings.google.show'))
            ->assertOk()
            ->assertViewIs('users.pengaturan-recall');
        $statusView->assertDontSee('secret-access-token-new');
        $statusView->assertDontSee('secret-refresh-token-456');
        $statusView->assertSee("id=\"tab-calendar\" data-settings-panel=\"calendar\"\n                    style=\"display: block;\"", false);
        $statusView->assertSee("id=\"tab-profil\" data-settings-panel=\"profil\"\n                    style=\"display: none;\"", false);

        // Setelah callback sukses lalu redirect ke settings.recall.edit, tab Integrasi Calendar langsung aktif
        $callbackFollow = $this->actingAs($member)
            ->withSession([
                'state' => 'state-follow-check',
                'google_oauth_user_id' => $member->id,
            ])
            ->followingRedirects()
            ->get(route('settings.google.callback', [
                'state' => 'state-follow-check',
                'code' => 'auth-code-3',
            ]))
            ->assertOk();
        $callbackFollow->assertSee("id=\"tab-calendar\" data-settings-panel=\"calendar\"\n                    style=\"display: block;\"", false);
        $callbackFollow->assertSee('Akun Google berhasil dihubungkan.');
    }

    public function test_tampered_state_or_missing_session_state_is_rejected(): void
    {
        $this->configureFakeGoogle();
        Http::fake();

        $member = $this->createMember('google_tamper');

        $this->actingAs($member)
            ->withSession([
                'state' => 'expected-state',
                'google_oauth_user_id' => $member->id,
            ])
            ->get(route('settings.google.callback', [
                'state' => 'tampered-state',
                'code' => 'auth-code',
            ]))
            ->assertForbidden();

        Http::assertNothingSent();
    }
}
