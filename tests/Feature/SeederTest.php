<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_seeder_creates_primary_admin_idempotently_and_prevents_public_takeover(): void
    {
        $adminEmail = trim((string) env('ADMIN_SEED_EMAIL', 'admin@gmail.com'));
        $adminPassword = (string) env('ADMIN_SEED_PASSWORD', 'admin123');
        $adminUsername = trim((string) env('ADMIN_SEED_USERNAME', 'administrator'));

        // Jalankan RoleSeeder dan AdminSeeder (dua kali untuk menguji idempotensi)
        $this->seed(RoleSeeder::class);
        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $this->assertSame(1, User::where('email', $adminEmail)->count());
        $this->assertSame(1, Role::where('name', 'admin')->count());

        $admin = User::with('roles')->where('email', $adminEmail)->firstOrFail();
        $this->assertSame('Administrator', $admin->name);
        $this->assertSame($adminUsername, $admin->username);
        $this->assertSame('active', $admin->account_status);
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertFalse($admin->hasRole('member'));

        // Pengguna publik tidak dapat mendaftarkan ulang email atau username admin
        $this->post(route('register.store'), [
            'name' => 'Penyerang',
            'username' => $adminUsername,
            'email' => $adminEmail,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors(['username', 'email']);

        // Akun Administrator utama dapat login dan mengakses dashboard admin
        $this->post(route('login.store'), [
            'email' => $adminEmail,
            'password' => $adminPassword,
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))->assertOk();
    }
}
