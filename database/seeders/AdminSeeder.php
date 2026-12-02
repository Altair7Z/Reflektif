<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Membuat akun Administrator utama pada skema users & role_user eksisting
     * tanpa mengubah struktur tabel maupun seeder lainnya.
     */
    public function run(): void
    {
        $email = trim((string) env('ADMIN_SEED_EMAIL', 'admin@gmail.com'));
        $password = (string) env('ADMIN_SEED_PASSWORD', 'admin123');
        $preferredUsername = trim((string) env('ADMIN_SEED_USERNAME', 'administrator'));

        DB::transaction(function () use ($email, $password, $preferredUsername): void {
            $adminRole = Role::query()->firstOrCreate(
                ['name' => 'admin'],
                ['description' => 'Administrator dengan akses penuh pengelolaan pengguna, role, dan data master.']
            );

            $adminUser = User::query()->where('email', $email)->first();

            if ($adminUser === null) {
                $username = User::query()->where('username', $preferredUsername)->exists()
                    ? $preferredUsername.'_'.substr(md5($email), 0, 6)
                    : $preferredUsername;

                $adminUser = new User([
                    'name' => 'Administrator',
                    'username' => $username,
                    'email' => $email,
                    'password' => Hash::make($password),
                    'journal_recall_notifications_enabled' => true,
                ]);
            } else {
                $adminUser->fill([
                    'name' => 'Administrator',
                    'password' => Hash::make($password),
                    'journal_recall_notifications_enabled' => true,
                ]);
            }

            $adminUser->forceFill([
                'email_verified_at' => $adminUser->email_verified_at ?? now(),
                'account_status' => 'active',
                'suspended_until' => null,
            ])->save();

            $adminUser->roles()->syncWithoutDetaching([$adminRole->id]);
        });
    }
}
