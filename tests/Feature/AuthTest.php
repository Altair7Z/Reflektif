<?php

namespace Tests\Feature;

use App\Models\ModerationAction;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_login_and_register_pages(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertViewIs('login');

        $this->get(route('register'))
            ->assertOk()
            ->assertViewIs('register');
    }

    public function test_guest_can_register_and_receives_server_enforced_defaults_and_member_role(): void
    {
        $this->seed(RoleSeeder::class);

        $response = $this->post(route('register.store'), [
            'name' => 'Khairi Nizar S.',
            'username' => 'k_Nizar.S',
            'email' => 'Nizar@Example.com',
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
            // Mencoba menyisipkan field internal/terlarang dari klien
            'account_status' => 'banned',
            'journal_recall_notifications_enabled' => false,
            'role' => 'admin',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success');
        $this->assertGuest();

        $user = User::where('email', 'nizar@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('Khairi Nizar S.', $user->name);
        $this->assertSame('k_Nizar.S', $user->username);
        $this->assertSame('active', $user->account_status);
        $this->assertTrue($user->journal_recall_notifications_enabled);
        $this->assertTrue(Hash::check('SecretPass123', $user->password));
        $this->assertNotSame('SecretPass123', $user->password);

        $user->load('roles');
        $this->assertTrue($user->hasRole('member'));
        $this->assertFalse($user->hasRole('admin'));
        $this->assertDatabaseCount('roles', 3);
    }

    public function test_guest_registration_auto_creates_only_member_role_without_seeder_and_reuses_it_for_multiple_users(): void
    {
        $this->assertDatabaseCount('roles', 0);

        $firstResponse = $this->post(route('register.store'), [
            'name' => 'Member Pertama',
            'username' => 'member_pertama',
            'email' => 'pertama@example.com',
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
            'account_status' => 'banned',
            'role' => 'admin',
        ]);

        $firstResponse->assertRedirect(route('login'));
        $firstResponse->assertSessionHas('success');
        $this->assertGuest();

        $this->assertDatabaseCount('roles', 1);
        $this->assertDatabaseHas('roles', [
            'name' => 'member',
            'description' => 'Pengguna standar yang dapat menulis jurnal dan berinteraksi dalam komunitas.',
        ]);
        $this->assertDatabaseMissing('roles', ['name' => 'admin']);
        $this->assertDatabaseMissing('roles', ['name' => 'moderator']);

        $firstUser = User::with('roles')->where('email', 'pertama@example.com')->firstOrFail();
        $this->assertSame('active', $firstUser->account_status);
        $this->assertTrue($firstUser->hasRole('member'));
        $this->assertFalse($firstUser->hasRole('admin'));
        $this->assertFalse($firstUser->hasRole('moderator'));

        // Pendaftaran user kedua tanpa seeder memakai ulang role member yang sama tanpa duplikasi
        $secondResponse = $this->post(route('register.store'), [
            'name' => 'Member Kedua',
            'username' => 'member_kedua',
            'email' => 'kedua@example.com',
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
        ]);

        $secondResponse->assertRedirect(route('login'));
        $this->assertDatabaseCount('roles', 1);
        $this->assertDatabaseCount('users', 2);

        $secondUser = User::with('roles')->where('email', 'kedua@example.com')->firstOrFail();
        $this->assertSame('active', $secondUser->account_status);
        $this->assertTrue($secondUser->hasRole('member'));

        // Akun yang baru terdaftar tanpa seeder dapat langsung login dan masuk ke dashboard member
        $this->post(route('login.store'), [
            'email' => 'pertama@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_registration_rejects_invalid_duplicate_or_unconfirmed_inputs(): void
    {
        User::factory()->create([
            'username' => 'sudah_ada',
            'email' => 'existing@example.com',
        ]);

        $response = $this->from(route('register'))->post(route('register.store'), [
            'name' => 'Ab',
            'username' => 'sudah ada!',
            'email' => 'existing@example.com',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
        ]);

        $response->assertRedirect(route('register'));
        $response->assertSessionHasErrors(['name', 'username', 'email', 'password']);
        $this->assertGuest();
    }

    public function test_member_can_login_regenerates_session_and_redirects_to_dashboard(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => 'member_login',
            'email' => 'member@example.com',
            'password' => 'PasswordAman123',
            'account_status' => 'active',
        ]);
        $user->roles()->attach($memberRole->id);

        $this->startSession();
        $previousSessionId = session()->getId();

        $response = $this->post(route('login.store'), [
            'email' => 'MEMBER@example.com',
            'password' => 'PasswordAman123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($previousSessionId, session()->getId());
    }

    public function test_admin_login_redirects_to_admin_dashboard(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create([
            'username' => 'admin_login',
            'email' => 'admin@example.com',
            'password' => 'PasswordAdmin123',
            'account_status' => 'active',
        ]);
        $admin->roles()->attach($adminRole->id);

        $response = $this->post(route('login.store'), [
            'email' => 'admin@example.com',
            'password' => 'PasswordAdmin123',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_login_with_remember_sets_recaller_cookie_and_remember_token(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $user = User::factory()->create([
            'username' => 'remember_user',
            'email' => 'remember@example.com',
            'password' => 'PasswordAman123',
            'account_status' => 'active',
            'remember_token' => null,
        ]);
        $user->roles()->attach($memberRole->id);

        $response = $this->post(route('login.store'), [
            'email' => 'remember@example.com',
            'password' => 'PasswordAman123',
            'remember' => '1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertCookie(Auth::guard()->getRecallerName());
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_moderator_login_redirects_to_moderator_workspace_when_available_or_home_fallback(): void
    {
        $moderatorRole = Role::firstOrCreate(['name' => 'moderator']);
        $moderator = User::factory()->create([
            'username' => 'moderator_user',
            'email' => 'mod@example.com',
            'password' => 'PasswordMod123',
            'account_status' => 'active',
        ]);
        $moderator->roles()->attach($moderatorRole->id);

        // Saat route moderation.reports.index tersedia, moderator diarahkan ke sana
        $this->post(route('login.store'), [
            'email' => 'mod@example.com',
            'password' => 'PasswordMod123',
        ])->assertRedirect(route('moderation.reports.index'));
    }

    public function test_user_without_recognized_role_redirects_to_home(): void
    {
        $unknownRole = Role::firstOrCreate(['name' => 'custom_guest']);
        $user = User::factory()->create([
            'username' => 'no_known_role',
            'email' => 'norole@example.com',
            'password' => 'PasswordAman123',
            'account_status' => 'active',
        ]);
        $user->roles()->attach($unknownRole->id);

        $this->post(route('login.store'), [
            'email' => 'norole@example.com',
            'password' => 'PasswordAman123',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_failed_login_uses_identical_generic_message_without_leaking_email_or_account_status(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);

        $activeUser = User::factory()->create([
            'username' => 'active_wrong_pass',
            'email' => 'active@example.com',
            'password' => 'CorrectPass123',
            'account_status' => 'active',
        ]);
        $activeUser->roles()->attach($memberRole->id);

        $banned = User::factory()->create([
            'username' => 'banned_user',
            'email' => 'banned@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'banned',
        ]);
        $banned->roles()->attach($memberRole->id);

        $suspendedFuture = User::factory()->create([
            'username' => 'suspended_future',
            'email' => 'suspended-future@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'suspended',
            'suspended_until' => now()->addDays(3),
        ]);
        $suspendedFuture->roles()->attach($memberRole->id);

        $suspendedIndefinite = User::factory()->create([
            'username' => 'suspended_indefinite',
            'email' => 'suspended-null@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'suspended',
            'suspended_until' => null,
        ]);
        $suspendedIndefinite->roles()->attach($memberRole->id);

        $unknownStatusUser = User::factory()->create([
            'username' => 'unknown_status',
            'email' => 'unknown-status@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'pending_review',
        ]);
        $unknownStatusUser->roles()->attach($memberRole->id);

        $cases = [
            ['email' => 'unknown@example.com', 'password' => 'AnyPass123'],
            ['email' => 'active@example.com', 'password' => 'WrongPass123'],
            ['email' => 'banned@example.com', 'password' => 'SecretPass123'],
            ['email' => 'suspended-future@example.com', 'password' => 'SecretPass123'],
            ['email' => 'suspended-null@example.com', 'password' => 'SecretPass123'],
            ['email' => 'unknown-status@example.com', 'password' => 'SecretPass123'],
        ];

        $messages = [];
        foreach ($cases as $payload) {
            $response = $this->from(route('login'))->post(route('login.store'), $payload);
            $response->assertRedirect(route('login'));
            $response->assertSessionHasErrors('email');
            $this->assertGuest();

            $errors = session('errors')->get('email');
            $messages[] = $errors[0];
        }

        // Semua kondisi gagal menghasilkan pesan yang persis sama tanpa membocorkan status atau keberadaan email
        $this->assertCount(1, array_unique($messages));
        $this->assertSame('banned', $banned->fresh()->account_status);
        $this->assertSame('suspended', $suspendedFuture->fresh()->account_status);
        $this->assertSame('suspended', $suspendedIndefinite->fresh()->account_status);
        $this->assertSame('pending_review', $unknownStatusUser->fresh()->account_status);
    }

    public function test_restricted_user_can_login_and_retains_restricted_account_status(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $restrictedUser = User::factory()->create([
            'username' => 'restricted_member',
            'email' => 'restricted@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'restricted',
        ]);
        $restrictedUser->roles()->attach($memberRole->id);

        $response = $this->post(route('login.store'), [
            'email' => 'restricted@example.com',
            'password' => 'SecretPass123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($restrictedUser);
        $this->assertSame('restricted', $restrictedUser->fresh()->account_status);
    }

    public function test_cross_role_intended_url_does_not_redirect_to_unauthorized_route(): void
    {
        $this->seed(RoleSeeder::class);
        $memberRole = Role::where('name', 'member')->firstOrFail();
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $moderatorRole = Role::where('name', 'moderator')->firstOrFail();

        $member = User::factory()->create([
            'username' => 'intended_member',
            'email' => 'intended-member@example.com',
            'password' => 'SecretPass123',
        ]);
        $member->roles()->attach($memberRole->id);

        $admin = User::factory()->create([
            'username' => 'intended_admin',
            'email' => 'intended-admin@example.com',
            'password' => 'SecretPass123',
        ]);
        $admin->roles()->attach($adminRole->id);

        $moderator = User::factory()->create([
            'username' => 'intended_mod',
            'email' => 'intended-mod@example.com',
            'password' => 'SecretPass123',
        ]);
        $moderator->roles()->attach($moderatorRole->id);

        // 1. Member yang sempat mengakses halaman admin tidak boleh diarahkan ke admin.dashboard saat login
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->post(route('login.store'), [
            'email' => 'intended-member@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));
        $this->assertFalse(session()->has('url.intended'));
        $this->post(route('logout'));

        // 2. Admin (non-member) yang sempat mengakses halaman member diarahkan ke admin.dashboard
        $this->get(route('journals.create'))->assertRedirect(route('login'));
        $this->post(route('login.store'), [
            'email' => 'intended-admin@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('admin.dashboard'));
        $this->post(route('logout'));

        // 3. Moderator yang sempat mengakses halaman admin tidak diarahkan ke admin.dashboard
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->post(route('login.store'), [
            'email' => 'intended-mod@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('moderation.reports.index'));
        $this->post(route('logout'));

        // 4. Intended URL eksternal diabaikan demi mencegah open redirect
        $this->withSession(['url.intended' => 'https://evil.example/phish'])
            ->post(route('login.store'), [
                'email' => 'intended-member@example.com',
                'password' => 'SecretPass123',
            ])
            ->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        // 5. Intended URL pada role yang memang dimiliki tetap bekerja normal
        $this->get(route('journals.create'))->assertRedirect(route('login'));
        $this->post(route('login.store'), [
            'email' => 'intended-member@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('journals.create'));
        $this->post(route('logout'));

        // 6. Pengguna multi-role (admin + member) tetap diizinkan menuju intended URL member
        $dualUser = User::factory()->create([
            'username' => 'intended_dual',
            'email' => 'intended-dual@example.com',
            'password' => 'SecretPass123',
        ]);
        $dualUser->roles()->attach([$adminRole->id, $memberRole->id]);

        $this->get(route('journals.create'))->assertRedirect(route('login'));
        $this->post(route('login.store'), [
            'email' => 'intended-dual@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('journals.create'));
        $this->post(route('logout'));

        // 7. Member yang mengakses route moderator tetap dialihkan ke dashboard member
        $this->get(route('moderation.reports.index'))->assertRedirect(route('login'));
        $this->post(route('login.store'), [
            'email' => 'intended-member@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_expired_suspension_reactivates_user_on_login_while_preserving_moderation_history(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $moderator = User::factory()->create(['username' => 'mod_actor']);

        $user = User::factory()->create([
            'username' => 'expired_suspended_user',
            'email' => 'expired@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'suspended',
            'suspended_until' => now()->subMinute(),
        ]);
        $user->roles()->attach($memberRole->id);

        $action = ModerationAction::create([
            'actor_user_id' => $moderator->id,
            'target_user_id' => $user->id,
            'action_type' => 'suspend_user',
            'notes' => 'Pelanggaran sementara.',
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this->post(route('login.store'), [
            'email' => 'expired@example.com',
            'password' => 'SecretPass123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $freshUser = $user->fresh();
        $this->assertSame('active', $freshUser->account_status);
        $this->assertNull($freshUser->suspended_until);
        $this->assertDatabaseHas('moderation_actions', [
            'id' => $action->id,
            'target_user_id' => $user->id,
            'action_type' => 'suspend_user',
        ]);
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), [
                'email' => 'ratelimit@example.com',
                'password' => 'WrongPass123',
            ]);
        }

        $this->post(route('login.store'), [
            'email' => 'ratelimit@example.com',
            'password' => 'WrongPass123',
        ])->assertStatus(429);
    }

    public function test_authenticated_user_can_logout_and_session_is_invalidated(): void
    {
        $user = User::factory()->create([
            'username' => 'logout_user',
        ]);

        $this->actingAs($user);
        $this->startSession();
        $oldSessionId = session()->getId();
        $oldToken = session()->token();

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
    }

    public function test_authenticated_user_cannot_access_guest_auth_routes(): void
    {
        $memberRole = Role::firstOrCreate(['name' => 'member']);
        $member = User::factory()->create([
            'username' => 'already_logged_in',
        ]);
        $member->roles()->attach($memberRole->id);

        $this->actingAs($member)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($member)
            ->post(route('register.store'), [
                'name' => 'Duplicate Try',
                'username' => 'dup_try',
                'email' => 'dup@example.com',
                'password' => 'SecretPass123',
                'password_confirmation' => 'SecretPass123',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('users', ['email' => 'dup@example.com']);

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create([
            'username' => 'admin_logged_in',
        ]);
        $admin->roles()->attach($adminRole->id);

        $this->actingAs($admin)
            ->get(route('login'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_guest_cannot_call_logout(): void
    {
        $this->post(route('logout'))
            ->assertRedirect(route('login'));
    }

    public function test_active_session_for_banned_member_is_terminated_and_blocked_without_intended_url(): void
    {
        $this->seed(RoleSeeder::class);
        $memberRole = Role::where('name', 'member')->firstOrFail();

        $user = User::factory()->create([
            'username' => 'session_banned',
            'email' => 'session-banned@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'active',
        ]);
        $user->roles()->attach($memberRole->id);

        $this->post(route('login.store'), [
            'email' => 'session-banned@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();

        // Status berubah menjadi banned saat sesi sudah aktif
        User::whereKey($user->id)->update(['account_status' => 'banned']);

        $blockedPost = $this->post(route('journals.store'), [
            'title' => 'Tidak Boleh Tersimpan',
            'content' => 'Konten saat banned.',
            'status' => 'published',
            'visibility' => 'private',
        ]);

        $blockedPost->assertRedirect(route('login'));
        $blockedPost->assertSessionHasErrors('email');
        $this->assertFalse(session()->has('url.intended'));
        $this->assertGuest();
        $this->assertDatabaseCount('journal_entries', 0);

        // Permintaan JSON saat sesi aktif & status banned juga memutus sesi dan menolak dengan 403 aman
        $this->post(route('login.store'), [
            'email' => 'session-banned@example.com',
            'password' => 'SecretPass123',
        ]); // Ditolak saat login (pastikan tidak login)
        $this->assertGuest();

        User::whereKey($user->id)->update(['account_status' => 'active']);
        $this->post(route('login.store'), [
            'email' => 'session-banned@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));
        User::whereKey($user->id)->update(['account_status' => 'banned']);

        $this->getJson(route('dashboard'))
            ->assertStatus(403)
            ->assertJsonMissingPath('account_status');
        $this->assertGuest();
    }

    public function test_active_session_for_suspended_or_unknown_status_across_roles_is_terminated_safely(): void
    {
        $this->seed(RoleSeeder::class);
        $memberRole = Role::where('name', 'member')->firstOrFail();
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $moderatorRole = Role::where('name', 'moderator')->firstOrFail();

        Route::get('/_test/moderator-protected', fn () => 'ok')
            ->middleware(['auth', 'role:moderator']);

        $member = User::factory()->create([
            'username' => 'session_susp_member',
            'email' => 'susp-member@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'active',
        ]);
        $member->roles()->attach($memberRole->id);

        $admin = User::factory()->create([
            'username' => 'session_susp_admin',
            'email' => 'susp-admin@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'active',
        ]);
        $admin->roles()->attach($adminRole->id);

        $moderator = User::factory()->create([
            'username' => 'session_unknown_mod',
            'email' => 'unknown-mod@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'active',
        ]);
        $moderator->roles()->attach($moderatorRole->id);

        $messages = [];

        // 1. Member suspended aktif (masa depan)
        $this->post(route('login.store'), [
            'email' => 'susp-member@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));

        User::whereKey($member->id)->update([
            'account_status' => 'suspended',
            'suspended_until' => now()->addHour(),
        ]);

        $resFuture = $this->get(route('dashboard'));
        $resFuture->assertRedirect(route('login'));
        $resFuture->assertSessionHasErrors('email');
        $this->assertFalse(session()->has('url.intended'));
        $this->assertGuest();
        $messages[] = session('errors')->get('email')[0];

        // 2. Admin suspended tanpa batas waktu (suspended_until = null)
        $this->post(route('login.store'), [
            'email' => 'susp-admin@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('admin.dashboard'));

        User::whereKey($admin->id)->update([
            'account_status' => 'suspended',
            'suspended_until' => null,
        ]);

        $resIndefinite = $this->get(route('admin.dashboard'));
        $resIndefinite->assertRedirect(route('login'));
        $resIndefinite->assertSessionHasErrors('email');
        $this->assertFalse(session()->has('url.intended'));
        $this->assertGuest();
        $messages[] = session('errors')->get('email')[0];

        // 3. Moderator dengan status akun tak dikenal (fail-closed)
        $this->actingAs($moderator);
        User::whereKey($moderator->id)->update(['account_status' => 'corrupted_unknown']);

        $resUnknown = $this->get('/_test/moderator-protected');
        $resUnknown->assertRedirect(route('login'));
        $resUnknown->assertSessionHasErrors('email');
        $this->assertFalse(session()->has('url.intended'));
        $this->assertGuest();
        $messages[] = session('errors')->get('email')[0];

        // Semua kondisi blokir menghasilkan pesan aman identik tanpa membocorkan status
        $this->assertCount(1, array_unique($messages));
        $this->assertStringNotContainsString('banned', strtolower($messages[0]));
        $this->assertStringNotContainsString('suspend', strtolower($messages[0]));

        // 4. Setelah sesi diakhiri saat suspended dan waktu berlalu, pengguna wajib login ulang untuk memulihkan akun
        User::whereKey($member->id)->update(['suspended_until' => now()->subMinute()]);
        $action = ModerationAction::create([
            'actor_user_id' => $moderator->id,
            'target_user_id' => $member->id,
            'action_type' => 'suspend_user',
            'notes' => 'Uji pemulihan setelah sesi diakhiri.',
            'expires_at' => now()->subMinute(),
        ]);

        // Belum login lagi -> masih ditolak sebagai guest
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        // Login kembali -> status pulih menjadi active dan log moderasi tetap utuh
        $this->post(route('login.store'), [
            'email' => 'susp-member@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->assertSame('active', $member->fresh()->account_status);
        $this->assertNull($member->fresh()->suspended_until);
        $this->assertDatabaseHas('moderation_actions', ['id' => $action->id]);
    }

    public function test_active_session_with_expired_suspension_recovers_and_logout_always_works(): void
    {
        $this->seed(RoleSeeder::class);
        $memberRole = Role::where('name', 'member')->firstOrFail();
        $modActor = User::factory()->create(['username' => 'mod_session_actor']);

        $member = User::factory()->create([
            'username' => 'session_recover_user',
            'email' => 'recover-session@example.com',
            'password' => 'SecretPass123',
            'account_status' => 'active',
        ]);
        $member->roles()->attach($memberRole->id);

        $this->post(route('login.store'), [
            'email' => 'recover-session@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));

        // Simulasikan sesi aktif yang masih ada saat batas suspend sudah terlewati
        User::whereKey($member->id)->update([
            'account_status' => 'suspended',
            'suspended_until' => now()->subMinute(),
        ]);
        $action = ModerationAction::create([
            'actor_user_id' => $modActor->id,
            'target_user_id' => $member->id,
            'action_type' => 'suspend_user',
            'notes' => 'Log harus tetap utuh.',
            'expires_at' => now()->subMinute(),
        ]);

        $this->get(route('dashboard'))->assertOk();
        $this->assertSame('active', $member->fresh()->account_status);
        $this->assertNull($member->fresh()->suspended_until);
        $this->assertDatabaseHas('moderation_actions', ['id' => $action->id]);

        // Route logout tetap berfungsi untuk mengakhiri sesi meski akun berstatus dibatasi atau diblokir
        User::whereKey($member->id)->update(['account_status' => 'banned']);
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }
}
